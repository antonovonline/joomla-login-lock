<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.loginlock
 */

defined('_JEXEC') or die;

jimport('joomla.form.formfield');

/**
 * Displays Login Lock storage status in the plugin settings form.
 */
class JFormFieldLoginlockstatus extends JFormField
{
    /** @var string */
    protected $type = 'Loginlockstatus';

    /**
     * @return  string
     */
    protected function getInput()
    {
        $db = JFactory::getDbo();
        $now = time();

        try
        {
            $query = $db->getQuery(true)
                ->select('COUNT(*)')
                ->select('MAX(' . $db->quoteName('expires_at') . ')')
                ->from($db->quoteName('#__loginlock_sessions'))
                ->where($db->quoteName('expires_at') . ' > ' . (int) $now);

            $db->setQuery($query);
            $row = $db->loadRow();
        }
        catch (RuntimeException $e)
        {
            return '<div class="alert alert-warning">' . JText::_('PLG_SYSTEM_LOGINLOCK_STATUS_STORAGE_UNAVAILABLE') . '</div>';
        }

        $count = isset($row[0]) ? (int) $row[0] : 0;
        $latestExpiresAt = isset($row[1]) ? (int) $row[1] : 0;

        if ($count < 1)
        {
            return '<div class="alert alert-info"><strong>' . JText::_('PLG_SYSTEM_LOGINLOCK_STATUS_LOCKED') . '</strong></div>';
        }

        $remainingSeconds = max(0, $latestExpiresAt - $now);
        $remaining = $this->formatDuration($remainingSeconds);

        return '<div class="alert alert-success"><strong>' . JText::_('PLG_SYSTEM_LOGINLOCK_STATUS_UNLOCKED') . '</strong><br />'
            . JText::sprintf('PLG_SYSTEM_LOGINLOCK_STATUS_UNLOCKED_DESC', $count, $remaining) . '</div>';
    }

    /**
     * @return  string
     */
    protected function getLabel()
    {
        return '';
    }

    /**
     * @param   integer  $seconds  Duration in seconds.
     *
     * @return  string
     */
    private function formatDuration($seconds)
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        return JText::sprintf('PLG_SYSTEM_LOGINLOCK_DURATION_HOURS_MINUTES', $hours, $minutes);
    }
}
