<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.loginlock
 *
 * @copyright   Copyright (C) 2026. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

defined('_JEXEC') or die;

jimport('joomla.plugin.plugin');

/**
 * Hides Joomla authentication entry points until the current browser is unlocked.
 */
class PlgSystemLoginlock extends JPlugin
{
    const COOKIE_NAME = 'joomla_loginlock_token';
    const TABLE_NAME = '#__loginlock_sessions';

    /** @var JApplicationCms */
    protected $app;

    /** @var JDatabaseDriver */
    protected $db;

    /**
     * Handle unlock requests and protect /administrator as early as possible.
     *
     * @return  void
     */
    public function onAfterInitialise()
    {
        $this->migratePlainSecretParameter();
        $this->purgeExpiredSessions();

        if ($this->handleUnlockRequest())
        {
            return;
        }

        if ($this->isAdministratorEntryRequest() && !$this->isCurrentBrowserUnlocked())
        {
            $this->redirectToSiteRoot();
        }
    }

    /**
     * Protect frontend com_users authentication views after routing, including SEF URLs.
     *
     * @return  void
     */
    public function onAfterRoute()
    {
        if ($this->app->isAdmin())
        {
            return;
        }

        if ($this->isFrontendAuthenticationRequest() && !$this->isCurrentBrowserUnlocked())
        {
            $this->redirectToSiteRoot();
        }
    }

    /**
     * Hash a newly entered secret before Joomla stores plugin parameters.
     *
     * @param   string   $context  Save context.
     * @param   object   $table    Extension table object.
     * @param   boolean  $isNew    Whether this is a new record.
     * @param   array    $data     Submitted data.
     *
     * @return  boolean
     */
    public function onExtensionBeforeSave($context, $table, $isNew, $data = array())
    {
        if ($context !== 'com_plugins.plugin')
        {
            return true;
        }

        if (!isset($table->element) || !isset($table->folder) || $table->element !== 'loginlock' || $table->folder !== 'system')
        {
            return true;
        }

        $params = $this->decodeParams(isset($table->params) ? $table->params : '');
        $newSecret = isset($params['secret_key_new']) ? trim($params['secret_key_new']) : '';

        if ($newSecret !== '')
        {
            $params['secret_hash'] = hash('sha256', $newSecret);
        }

        $params['secret_key_new'] = '';
        $table->params = json_encode($params);

        return true;
    }


    /**
     * Hash a secret that was saved while the disabled plugin could not receive save events.
     *
     * @return  void
     */
    private function migratePlainSecretParameter()
    {
        $plainSecret = trim((string) $this->params->get('secret_key_new', ''));

        if ($plainSecret === '')
        {
            return;
        }

        $params = $this->params->toArray();
        $params['secret_hash'] = hash('sha256', $plainSecret);
        $params['secret_key_new'] = '';

        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName('#__extensions'))
            ->set($this->db->quoteName('params') . ' = ' . $this->db->quote(json_encode($params)))
            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('plugin'))
            ->where($this->db->quoteName('folder') . ' = ' . $this->db->quote('system'))
            ->where($this->db->quoteName('element') . ' = ' . $this->db->quote('loginlock'));

        try
        {
            $this->db->setQuery($query);
            $this->db->execute();
            $this->params->set('secret_hash', $params['secret_hash']);
            $this->params->set('secret_key_new', '');
        }
        catch (RuntimeException $e)
        {
            $this->params->set('secret_key_new', '');
        }
    }

    /**
     * Validate the unlock URL, create a browser token and redirect to administrator.
     *
     * @return  boolean  True when an unlock request was handled.
     */
    private function handleUnlockRequest()
    {
        $input = $this->app->input;
        $parameterName = $this->getParameterName();
        $providedSecret = $input->get($parameterName, null, 'raw');

        if ($providedSecret === null)
        {
            return false;
        }

        if (!$this->isValidSecret($providedSecret))
        {
            $this->throwNotFound();
        }

        $token = $this->createToken();
        $expiresAt = time() + ($this->getUnlockHours() * 3600);

        if (!$this->storeToken($token, $expiresAt))
        {
            $this->throwNotFound();
        }

        $this->setUnlockCookie($token, $expiresAt);
        $this->app->redirect(JUri::root() . 'administrator/');

        return true;
    }

    /**
     * @return  boolean
     */
    private function isAdministratorEntryRequest()
    {
        if (!$this->app->isAdmin())
        {
            return false;
        }

        $user = JFactory::getUser();

        if (!$user->guest)
        {
            return false;
        }

        return true;
    }

    /**
     * @return  boolean
     */
    private function isFrontendAuthenticationRequest()
    {
        $input = $this->app->input;
        $option = $input->getCmd('option');
        $view = $input->getCmd('view');
        $task = $input->getCmd('task');

        if ($option !== 'com_users')
        {
            return false;
        }

        if (in_array($view, array('login', 'registration', 'reset', 'remind'), true))
        {
            return true;
        }

        return in_array($task, array(
            'user.login',
            'registration.register',
            'reset.request',
            'reset.confirm',
            'reset.complete',
            'remind.remind'
        ), true);
    }

    /**
     * @return  boolean
     */
    private function isCurrentBrowserUnlocked()
    {
        $token = $this->app->input->cookie->get(self::COOKIE_NAME, '', 'raw');

        if ($token === '' || !$this->isTokenFormatValid($token))
        {
            return false;
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName(self::TABLE_NAME))
            ->where($this->db->quoteName('token_hash') . ' = ' . $this->db->quote(hash('sha256', $token)))
            ->where($this->db->quoteName('expires_at') . ' > ' . (int) time());

        try
        {
            $this->db->setQuery($query, 0, 1);

            return (bool) $this->db->loadResult();
        }
        catch (RuntimeException $e)
        {
            return false;
        }
    }

    /**
     * @param   string  $secret  Secret from the unlock URL.
     *
     * @return  boolean
     */
    private function isValidSecret($secret)
    {
        $secretHash = trim((string) $this->params->get('secret_hash', ''));

        if ($secretHash === '' || !preg_match('/^[a-f0-9]{64}$/i', $secretHash))
        {
            return false;
        }

        return $this->constantTimeEquals(strtolower($secretHash), hash('sha256', (string) $secret));
    }

    /**
     * @param   string   $token      Raw token.
     * @param   integer  $expiresAt  Expiration timestamp.
     *
     * @return  boolean
     */
    private function storeToken($token, $expiresAt)
    {
        $now = time();
        $columns = array('token_hash', 'expires_at', 'created_at');
        $values = array(
            $this->db->quote(hash('sha256', $token)),
            (int) $expiresAt,
            (int) $now
        );

        $query = $this->db->getQuery(true)
            ->insert($this->db->quoteName(self::TABLE_NAME))
            ->columns($this->db->quoteName($columns))
            ->values(implode(',', $values));

        try
        {
            $this->db->setQuery($query);
            $this->db->execute();
        }
        catch (RuntimeException $e)
        {
            return false;
        }

        return true;
    }

    /**
     * @return  void
     */
    private function purgeExpiredSessions()
    {
        $query = $this->db->getQuery(true)
            ->delete($this->db->quoteName(self::TABLE_NAME))
            ->where($this->db->quoteName('expires_at') . ' <= ' . (int) time());

        try
        {
            $this->db->setQuery($query);
            $this->db->execute();
        }
        catch (RuntimeException $e)
        {
            // Fail safely. A broken storage table must never unlock protected routes.
        }
    }

    /**
     * @param   string   $token      Raw token.
     * @param   integer  $expiresAt  Expiration timestamp.
     *
     * @return  void
     */
    private function setUnlockCookie($token, $expiresAt)
    {
        $parts = array(
            rawurlencode(self::COOKIE_NAME) . '=' . rawurlencode($token),
            'Expires=' . gmdate('D, d M Y H:i:s', $expiresAt) . ' GMT',
            'Max-Age=' . max(0, $expiresAt - time()),
            'Path=/',
            'HttpOnly',
            'SameSite=Lax'
        );

        if ($this->isHttps())
        {
            $parts[] = 'Secure';
        }

        header('Set-Cookie: ' . implode('; ', $parts), false);
    }

    /**
     * @return  string
     */
    private function createToken()
    {
        $bytes = false;
        $strong = false;

        if (function_exists('openssl_random_pseudo_bytes'))
        {
            $bytes = openssl_random_pseudo_bytes(32, $strong);
        }

        if ($bytes === false || strlen($bytes) < 32)
        {
            $bytes = uniqid('', true) . mt_rand() . microtime(true);
        }

        return hash('sha256', $bytes . JFactory::getConfig()->get('secret'));
    }

    /**
     * @param   string  $token  Token to validate.
     *
     * @return  boolean
     */
    private function isTokenFormatValid($token)
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/i', $token);
    }

    /**
     * @param   string  $known   Known value.
     * @param   string  $user    User value.
     *
     * @return  boolean
     */
    private function constantTimeEquals($known, $user)
    {
        if (function_exists('hash_equals'))
        {
            return hash_equals($known, $user);
        }

        if (strlen($known) !== strlen($user))
        {
            return false;
        }

        $result = 0;
        $length = strlen($known);

        for ($i = 0; $i < $length; $i++)
        {
            $result |= ord($known[$i]) ^ ord($user[$i]);
        }

        return $result === 0;
    }

    /**
     * @return  integer
     */
    private function getUnlockHours()
    {
        $hours = (int) $this->params->get('unlock_hours', 24);

        if ($hours < 1)
        {
            return 24;
        }

        return $hours;
    }

    /**
     * @return  string
     */
    private function getParameterName()
    {
        $name = trim((string) $this->params->get('parameter_name', 'loginlock'));

        return preg_match('/^[A-Za-z0-9_\-]+$/', $name) ? $name : 'loginlock';
    }

    /**
     * @return  boolean
     */
    private function isHttps()
    {
        $https = isset($_SERVER['HTTPS']) ? strtolower((string) $_SERVER['HTTPS']) : '';

        if ($https !== '' && $https !== 'off')
        {
            return true;
        }

        return isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
    }

    /**
     * @param   string  $params  JSON params.
     *
     * @return  array
     */
    private function decodeParams($params)
    {
        $decoded = json_decode((string) $params, true);

        return is_array($decoded) ? $decoded : array();
    }


    /**
     * Redirect locked protected routes to the public site homepage.
     *
     * @return  void
     */
    private function redirectToSiteRoot()
    {
        $this->app->redirect(JUri::root());
    }

    /**
     * @return  void
     *
     * @throws  Exception
     */
    private function throwNotFound()
    {
        throw new Exception('Not Found', 404);
    }
}
