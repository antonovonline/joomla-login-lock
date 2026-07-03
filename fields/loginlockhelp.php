<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.loginlock
 */

defined('_JEXEC') or die;

jimport('joomla.form.formfield');

/**
 * Displays short setup instructions in the plugin settings form.
 */
class JFormFieldLoginlockhelp extends JFormField
{
    /** @var string */
    protected $type = 'Loginlockhelp';

    /**
     * @return  string
     */
    protected function getInput()
    {
        $parameterName = $this->form->getValue('parameter_name', 'params', 'loginlock');
        $parameterName = preg_match('/^[A-Za-z0-9_\-]+$/', $parameterName) ? $parameterName : 'loginlock';
        $unlockUrl = JUri::root() . '?' . $parameterName . '=SECRET_KEY';

        return '<div class="alert alert-info">'
            . '<ol>'
            . '<li>' . JText::_('PLG_SYSTEM_LOGINLOCK_HELP_STEP_SECRET') . '</li>'
            . '<li>' . JText::_('PLG_SYSTEM_LOGINLOCK_HELP_STEP_SAVE_ENABLE') . '</li>'
            . '<li>' . JText::sprintf('PLG_SYSTEM_LOGINLOCK_HELP_STEP_UNLOCK', '<code>' . htmlspecialchars($unlockUrl, ENT_COMPAT, 'UTF-8') . '</code>') . '</li>'
            . '</ol>'
            . '</div>';
    }

    /**
     * @return  string
     */
    protected function getLabel()
    {
        return '';
    }
}
