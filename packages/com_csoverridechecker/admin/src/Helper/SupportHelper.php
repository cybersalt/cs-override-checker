<?php

/**
 * @package     Csoverridechecker
 * @copyright   Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Where to get help, from Options → Support. Every failure message that
 * the admin can't fix by changing their own input ends with the same
 * "please contact …" sentence built here, so the support address is in
 * the message rather than somewhere they have to go and look.
 *
 * Defaults are Cybersalt's. A site that resells or supports this for its
 * own clients can put its own email, form and name in Options.
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csoverridechecker\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;

final class SupportHelper
{
    public const DEFAULT_EMAIL = 'support@cybersalt.com';

    public const DEFAULT_URL = 'https://www.cybersalt.com/services/support-request-form';

    /**
     * @return array{email: string, url: string, label: string}
     */
    public static function details(): array
    {
        try {
            $params = ComponentHelper::getParams('com_csoverridechecker');
        } catch (\Throwable $e) {
            $params = null;
        }

        $email = trim((string) ($params ? $params->get('support_email', self::DEFAULT_EMAIL) : self::DEFAULT_EMAIL));
        $url   = trim((string) ($params ? $params->get('support_url', self::DEFAULT_URL) : self::DEFAULT_URL));
        $label = trim((string) ($params ? $params->get('support_label', '') : ''));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }

        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $url = '';
        }

        return [
            'email' => $email,
            'url'   => $url,
            'label' => $label !== '' ? $label : (string) Text::_('COM_CSOVERRIDECHECKER_SUPPORT_DEFAULT_LABEL'),
        ];
    }

    /**
     * "If this keeps happening, please contact Cybersalt support
     * (support@cybersalt.com / https://…)." With $html the email and URL
     * are links; every value is escaped either way.
     */
    public static function getContactSentence(bool $html = true): string
    {
        $d = self::details();
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $parts = [];

        if ($d['email'] !== '') {
            $parts[] = $html ? '<a href="mailto:' . $e($d['email']) . '">' . $e($d['email']) . '</a>' : $d['email'];
        }

        if ($d['url'] !== '') {
            $parts[] = $html
                ? '<a href="' . $e($d['url']) . '" target="_blank" rel="noopener noreferrer">' . $e($d['url']) . '</a>'
                : $d['url'];
        }

        $label = $html ? $e($d['label']) : $d['label'];

        return $parts === []
            ? Text::sprintf('COM_CSOVERRIDECHECKER_SUPPORT_CONTACT', $label)
            : Text::sprintf('COM_CSOVERRIDECHECKER_SUPPORT_CONTACT_DETAILS', $label, implode(' / ', $parts));
    }

    /**
     * $message followed by the contact sentence.
     */
    public static function withContact(string $message, bool $html = true): string
    {
        return rtrim($message) . ' ' . self::getContactSentence($html);
    }
}
