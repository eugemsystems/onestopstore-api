<?php

namespace App\Support;

/** Settings that anyone may read: every field stays, but passwords and keys are emptied. */
class PublicSettings
{
    private const PRIVATE = '/pass(word|phrase)?$|password|passphrase|secret|token|private|api_?key|auth_?key|encryption_key|integration_key|merchant_(id|key)|^key$|mail_(host|port|username|encryption)|mailgun/i';

    public static function clean(mixed $values): mixed
    {
        if (!is_array($values)) {
            return $values;
        }

        foreach ($values as $name => $value) {
            if (is_array($value)) {
                $values[$name] = self::clean($value);
            } elseif (is_string($name) && (is_string($value) || is_numeric($value)) && preg_match(self::PRIVATE, $name)) {
                $values[$name] = '';
            }
        }

        return $values;
    }
}
