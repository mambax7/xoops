<?php
/**
 * XOOPS mailer
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @since               2.0.0
 * @author              Kazumi Ono (AKA onokazu) http://www.myweb.ne.jp/, http://jp.xoops.org/
 * @deprecated          use {@link XoopsMultiMailer} instead.
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

xoops_loadLanguage('mail');

/**
 * The new Multimailer class that will carry out the actual sending and will later replace this class.
 * If you're writing new code, please use that class instead.
 */
include_once $GLOBALS['xoops']->path('class/mail/xoopsmultimailer.php');
require_once $GLOBALS['xoops']->path('class/language/RecipientMailResolver.php');

/**
 * Class for sending mail.
 *
 * Changed to use the facilities of  {@link XoopsMultiMailer}
 *
 * @package    class
 * @subpackage mail
 * @author     Kazumi Ono <onokazu@xoops.org>
 */
class XoopsMailer
{
    /**
     * reference to a {@link XoopsMultiMailer}
     *
     * @var XoopsMultiMailer
     * @access private
     * @since  21.02.2003 14:14:13
     */
    public $multimailer;
    // sender email address
    // private
    public $fromEmail;
    // sender name
    // private
    public $fromName;
    // RMV-NOTIFY
    // sender UID
    // private
    public $fromUser;
    public $priority;
    // array of user class objects
    // private
    public $toUsers;
    // array of email addresses
    // private
    public $toEmails;
    // custom headers
    // private
    public $headers;
    // subject of mail
    // private
    public $subject;
    // body of mail
    // private
    public $body;
    // error messages
    // private
    public $errors;
    // messages upon success
    // private
    public $success;
    // private
    public $isMail;
    // private
    public $isPM;
    // private
    public $assignedTags;
    // private
    public $template;
    // private
    public $templatedir;
    // optional translation key retained by notification dispatch
    public string $subjectKey;
    // module dirname owning subjectKey (empty for core keys)
    public string $subjectDirname;
    // transient per-recipient input consumed by the public getTemplatePath() extension point
    private string $templatePreference = '';
    public $LE;
    // protected
    public $charSet = 'iso-8859-1';
    // protected
    public $encoding = '8bit';

    /**
     * Constructor
     *
     * @return XoopsMailer
     */
    public function __construct()
    {
        $this->multimailer = new XoopsMultiMailer();
        $this->reset();
    }

    /**
     * PHP 4 style constructor compatibility shim
     *
     * @deprecated all callers should be using parent::__construct()
     */
    public function XoopsMailer()
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
        trigger_error("Should call parent::__construct in {$trace[0]['file']} line {$trace[0]['line']},", E_USER_DEPRECATED);
        self::__construct();
    }

    /**
     * @param bool $value
     */
    public function setHTML($value = true)
    {
        $this->multimailer->isHTML($value);
    }

    // public
    // reset all properties to default
    public function reset()
    {
        $this->fromEmail    = '';
        $this->fromName     = '';
        $this->fromUser     = null; // RMV-NOTIFY
        $this->priority     = '';
        $this->toUsers      = [];
        $this->toEmails     = [];
        $this->headers      = [];
        $this->subject      = '';
        $this->body         = '';
        $this->errors       = [];
        $this->success      = [];
        $this->isMail       = false;
        $this->isPM         = false;
        $this->assignedTags = [];
        $this->template           = '';
        $this->templatedir        = '';
        $this->subjectKey         = '';
        $this->subjectDirname     = '';
        $this->templatePreference = '';
        // Change below to \r\n if you have problem sending mail
        $this->LE = "\n";
    }

    // public
    /**
     * @param string|null $value
     */
    public function setTemplateDir($value = null)
    {
        if ($value === null && is_object($GLOBALS['xoopsModule'])) {
            $value = $GLOBALS['xoopsModule']->getVar('dirname', 'n');
        } else {
            $value = str_replace(DIRECTORY_SEPARATOR, '/', $value);
        }
        $this->templatedir = $value;
    }

    // private
    /**
     * @return bool|string
     */
    public function getTemplatePath()
    {
        return $this->createRecipientMailResolver()->templatePath(
            (string) $this->templatedir,
            (string) $this->template,
            $this->templatePreference,
        );
    }

    // public
    /**
     * @param $value
     */
    public function setTemplate($value)
    {
        $this->template = $value;
    }

    // pupblic
    /**
     * @param $value
     */
    public function setFromEmail($value)
    {
        $this->fromEmail = trim($value);
    }

    // public
    /**
     * @param $value
     */
    public function setFromName($value)
    {
        $this->fromName = trim($value);
    }

    // RMV-NOTIFY
    // public
    /**
     * @param $user
     */
    public function setFromUser($user)
    {
        if (strtolower(get_class($user)) === 'xoopsuser') {
            $this->fromUser = &$user;
        }
    }

    // public
    /**
     * @param $value
     */
    public function setPriority($value)
    {
        $this->priority = trim($value);
    }

    // public
    /**
     * @param $value
     */
    public function setSubject($value)
    {
        $this->subject         = trim($value);
        $this->subjectKey      = '';
        $this->subjectDirname = '';
    }

    /**
     * Retain an optional notification subject key for recipient-scoped resolution.
     * Existing callers that only call setSubject() continue to use their literal unchanged.
     *
     * @param string $key language key
     * @param string $dirname owning module dirname, empty for core keys
     * @return void
     */
    public function setSubjectKey($key, $dirname = '')
    {
        $this->subjectKey     = trim((string) $key);
        $this->subjectDirname = trim((string) $dirname);
    }

    // public
    /**
     * @param $value
     */
    public function setBody($value)
    {
        $this->body = trim($value);
    }

    // public
    public function useMail()
    {
        $this->isMail = true;
    }

    // public
    public function usePM()
    {
        $this->isPM = true;
    }

    // public
    /**
     * @param bool $debug
     *
     * @return bool
     */
    public function send($debug = false)
    {
        global $xoopsConfig;
        if ($this->body == '' && $this->template == '') {
            if ($debug) {
                $this->errors[] = _MAIL_MSGBODY;
            }
            return false;
        }

        // for sending mail only
        $headers = '';
        if ($this->isMail || !empty($this->toEmails)) {
            if (!empty($this->priority)) {
                $this->headers[] = 'X-Priority: ' . $this->priority;
            }
            // $this->headers[] = "X-Mailer: PHP/".phpversion();
            // $this->headers[] = "Return-Path: ".$this->fromEmail;
            $headers = implode($this->LE, $this->headers);
        }
        // TODO: we should have an option of no-reply for private messages and emails
        // to which we do not accept replies.  e.g. the site admin doesn't want a
        // a lot of message from people trying to unsubscribe.  Just make sure to
        // give good instructions in the message.
        // add some standard tags (user-dependent tags are included later)
        global $xoopsConfig;

        $this->assign('X_ADMINMAIL', $xoopsConfig['adminmail']);
        $this->assign('X_SITENAME', $xoopsConfig['sitename']);
        $this->assign('X_SITEURL', XOOPS_URL . '/');
        // TODO: also X_ADMINNAME??
        // TODO: X_SIGNATURE, X_DISCLAIMER ?? - these are probably best
        // done as includes if mail templates ever get this sophisticated
        $resolver = $this->createRecipientMailResolver();
        $subjectTemplate = $this->subject;
        $bodyTemplate = $this->body;

        // send mail to specified mail addresses, if any
        if ('' !== $this->template && !empty($this->toEmails)) {
            $bodyTemplate = $this->readTemplatePath($this->getTemplatePath());
            if (false === $bodyTemplate) {
                if ($debug) {
                    $this->errors[] = _MAIL_FAILOPTPL;
                }
                return false;
            }
        }
        $directBody = $this->normalizeBody($this->replaceAssignedTags($bodyTemplate));
        $directSubject = $resolver->subject(
            (string) $this->subjectKey,
            $subjectTemplate,
            (string) $this->subjectDirname,
        );
        $directSubject = $this->replaceAssignedTags($directSubject);
        $this->body = $directBody;
        $this->subject = $directSubject;
        foreach ($this->toEmails as $mailaddr) {
            if (!$this->sendMail($mailaddr, $directSubject, $directBody, $headers)) {
                if ($debug) {
                    $this->errors[] = sprintf(_MAIL_SENDMAILNG, htmlspecialchars($mailaddr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
            } else {
                if ($debug) {
                    $this->success[] = sprintf(_MAIL_MAILGOOD, htmlspecialchars($mailaddr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
            }
        }
        // send message to specified users, if any
        // NOTE: we don't send to LIST of recipients, because the tags
        // below are dependent on the user identity; i.e. each user
        // receives (potentially) a different message
        $templateFailure = false;
        foreach ($this->toUsers as $user) {
            $preference = $this->userLanguage($user);
            $recipientBody = $bodyTemplate;
            if ('' !== $this->template) {
                $recipientBody = $this->readTemplate($preference);
                if (false === $recipientBody) {
                    $templateFailure = true;
                    if ($debug) {
                        $this->errors[] = _MAIL_FAILOPTPL;
                    }
                    continue;
                }
            }
            $recipientBody = $this->normalizeBody($this->replaceAssignedTags($recipientBody));
            $recipientSubject = $resolver->subject(
                (string) $this->subjectKey,
                $subjectTemplate,
                (string) $this->subjectDirname,
                $preference,
            );
            $recipientSubject = $this->replaceAssignedTags($recipientSubject);
            // set some user specific variables
            $subject = str_replace('{X_UNAME}', $user->getVar('uname'), $recipientSubject);
            $text    = str_replace('{X_UID}', $user->getVar('uid'), $recipientBody);
            $text    = str_replace('{X_UEMAIL}', $user->getVar('email'), $text);
            $text    = str_replace('{X_UNAME}', $user->getVar('uname'), $text);
            if ($user->getVar('name') == '') {
                $x_name = $user->getVar('uname');
            } else {
                $x_name = $user->getVar('name');
            }
            $text    = str_replace('{X_NAME}', $x_name, $text);
            $text    = str_replace('{X_UACTLINK}', XOOPS_URL . '/register.php?op=actv&id=' . $user->getVar('uid') . '&actkey=' . $user->getVar('actkey'), $text);
            // send mail
            if ($this->isMail) {
                if (!$this->sendMail($user->getVar('email'), $subject, $text, $headers)) {
                    if ($debug) {
                        $this->errors[] = sprintf(_MAIL_SENDMAILNG, $user->getVar('uname'));
                    }
                } else {
                    if ($debug) {
                        $this->success[] = sprintf(_MAIL_MAILGOOD, $user->getVar('uname'));
                    }
                }
            }
            // send private message
            if ($this->isPM) {
                if (!$this->sendPM($user->getVar('uid'), $subject, $text)) {
                    if ($debug) {
                        $this->errors[] = sprintf(_MAIL_SENDPMNG, $user->getVar('uname'));
                    }
                } else {
                    if ($debug) {
                        $this->success[] = sprintf(_MAIL_PMGOOD, $user->getVar('uname'));
                    }
                }
            }
            flush();
        }
        return !$templateFailure && !(count($this->errors) > 0);
    }

    /** Build the recipient resource resolver once per dispatch without changing global locale state. */
    protected function createRecipientMailResolver(): XoopsRecipientMailResolver
    {
        $database = $GLOBALS['xoopsDB'] ?? null;
        if (!($database instanceof XoopsMySQLDatabase)) {
            $database = null;
        }

        return XoopsRecipientMailResolver::fromEnvironment(
            XOOPS_ROOT_PATH,
            (string) ($GLOBALS['xoopsConfig']['language'] ?? 'english'),
            $database,
        );
    }

    /** @return string|false */
    private function readTemplate(string $preference): string|false
    {
        $previousPreference = $this->templatePreference;
        $this->templatePreference = $preference;
        try {
            $path = $this->getTemplatePath();
        } finally {
            $this->templatePreference = $previousPreference;
        }

        return $this->readTemplatePath($path);
    }

    /**
     * @param string|false $path readable template path
     * @return string|false
     */
    private function readTemplatePath(string|false $path): string|false
    {
        if (false === $path) {
            return false;
        }

        $contents = file_get_contents($path);

        return is_string($contents) ? trim($contents) : false;
    }

    private function userLanguage(object $user): string
    {
        if (!method_exists($user, 'getVars') || !method_exists($user, 'getVar')) {
            return '';
        }
        $vars = $user->getVars();
        if (!is_array($vars) || !array_key_exists('user_language', $vars)) {
            return '';
        }

        return trim((string) $user->getVar('user_language', 'n'));
    }

    private function replaceAssignedTags(string $text): string
    {
        foreach ($this->assignedTags as $key => $value) {
            $text = str_replace('{' . $key . '}', $value, $text);
        }

        return $text;
    }

    private function normalizeBody(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);

        return str_replace("\n", $this->LE, $body);
    }

    // private
    /**
     * @param $uid
     * @param $subject
     * @param $body
     *
     * @return bool
     */
    public function sendPM($uid, $subject, $body)
    {
        global $xoopsUser;
        $pm_handler = xoops_getHandler('privmessage');
        $pm         = $pm_handler->create();
        $pm->setVar('subject', $subject);
        // RMV-NOTIFY
        $pm->setVar('from_userid', !empty($this->fromUser) ? $this->fromUser->getVar('uid') : (empty($xoopsUser) ? 1 : $xoopsUser->getVar('uid')));
        $pm->setVar('msg_text', $body);
        $pm->setVar('to_userid', $uid);
        if (!$pm_handler->insert($pm)) {
            return false;
        }

        return true;
    }

    /**
     * Send email
     *
     * Uses the new XoopsMultiMailer
     *
     * @param $email
     * @param $subject
     * @param $body
     * @param $headers
     *
     * @return bool
     */
    public function sendMail($email, $subject, $body, $headers)
    {
        $subject = $this->encodeSubject($subject);
        $this->encodeBody($body);
        $this->multimailer->clearAllRecipients();
        $this->multimailer->Subject = $subject;
        $this->multimailer->Body = $body;
        $this->multimailer->CharSet = $this->charSet;
        $this->multimailer->Encoding = $this->encoding;
        if (!empty($this->fromName)) {
            $this->multimailer->FromName = $this->encodeFromName($this->fromName);
        }
        if (!empty($this->fromEmail)) {
            $this->multimailer->Sender = $this->multimailer->From = $this->fromEmail;
        }

        $this->multimailer->clearCustomHeaders();
        foreach ($this->headers as $header) {
            $this->multimailer->addCustomHeader($header);
        }
        try {
            // Refuses an address that is not valid, so the next recipients still get their e-mail.
            $this->multimailer->addAddress((string) $email);
            // Transport errors can quote the remote server's reply; the error
            // list is rendered as HTML, so they are stored escaped like the
            // other entries (language strings and escaped user names).
            if (!$this->multimailer->send()) {
                $this->errors[] = htmlspecialchars((string) $this->multimailer->ErrorInfo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                return false;
            }
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            // Normalize PHPMailer exceptions to XOOPS' error array
            $this->errors[] = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return false;
        }

        return true;
    }

    // public
    /**
     * @param bool $ashtml
     *
     * @return string
     */
    public function getErrors($ashtml = true)
    {
        if (!$ashtml) {
            return $this->errors;
        } else {
            if (!empty($this->errors)) {
                $ret = '<h4>' . _ERRORS . '</h4>';
                foreach ($this->errors as $error) {
                    $ret .= $error . '<br>';
                }
            } else {
                $ret = '';
            }

            return $ret;
        }
    }

    // public
    /**
     * @param bool $ashtml
     *
     * @return string
     */
    public function getSuccess($ashtml = true)
    {
        if (!$ashtml) {
            return $this->success;
        } else {
            $ret = '';
            if (!empty($this->success)) {
                foreach ($this->success as $suc) {
                    $ret .= $suc . '<br>';
                }
            }

            return $ret;
        }
    }

    // public
    /**
     * @param array|string $tag
     * @param mixed $value
     */
    public function assign($tag, $value = null)
    {
        if (is_array($tag)) {
            foreach ($tag as $k => $v) {
                $this->assign($k, $v);
            }
        } else {
            if (!empty($tag) && isset($value)) {
                $tag = strtoupper(trim($tag));
                // RMV-NOTIFY
                // TEMPORARY FIXME: until the X_tags are all in here
                // if ( substr($tag, 0, 2) != "X_" ) {
                $this->assignedTags[$tag] = $value;
                // }
            }
        }
    }

    // public
    /**
     * @param $value
     */
    public function addHeaders($value)
    {
        $this->headers[] = trim($value) . $this->LE;
    }

    // public
    /**
     * An address that is not valid is reported by send(), in the list of errors. An empty one is left out.
     *
     * @param string|array<array-key, mixed> $email one address or several
     */
    public function setToEmails($email)
    {
        if (!is_array($email)) {
            $email = trim((string) $email);
            if ($email !== '') {
                $this->toEmails[] = $email;
            }
        } else {
            foreach ($email as $e) {
                $this->setToEmails($e);
            }
        }
    }

    // public
    /**
     * @param $user
     */
    public function setToUsers($user)
    {
        if (!is_array($user)) {
            if (strtolower(get_class($user)) === 'xoopsuser') {
                array_push($this->toUsers, $user);
            }
        } else {
            foreach ($user as $u) {
                $this->setToUsers($u);
            }
        }
    }

    // public
    /**
     * @param $group
     */
    public function setToGroups($group)
    {
        if (!is_array($group)) {
            if (strtolower(get_class($group)) === 'xoopsgroup') {
                /** @var XoopsMemberHandler $member_handler */
                $member_handler = xoops_getHandler('member');
                $this->setToUsers($member_handler->getUsersByGroup($group->getVar('groupid'), true));
            }
        } else {
            foreach ($group as $g) {
                $this->setToGroups($g);
            }
        }
    }

    // abstract
    // to be overridden by lang specific mail class, if needed
    /**
     * @param $text
     *
     * @return mixed
     */
    public function encodeFromName($text)
    {
        return $text;
    }

    // abstract
    // to be overridden by lang specific mail class, if needed
    /**
     * @param $text
     *
     * @return mixed
     */
    public function encodeSubject($text)
    {
        return $text;
    }

    // abstract
    // to be overridden by lang specific mail class, if needed
    /**
     * @param $text
     */
    public function encodeBody(&$text) {}
}
