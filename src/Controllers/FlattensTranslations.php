<?php

namespace Empuxa\LocaleViaApi\Controllers;

trait FlattensTranslations
{
    protected function flattenGroups(array $groups): array
    {
        // Laravel resolves the first segment as the group. Keep its values on overlap.
        ksort($groups, SORT_STRING);
        $flat = [];
        foreach ($groups as $group => $translations) {
            $flat += $this->flattenArray($translations, (string) $group);
        }

        return $flat;
    }

    /**
     * Flatten a multi-dimensional associative array with dot notation keys.
     */
    protected function flattenArray(array $array, string $prefix = ''): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $newKey = $prefix ? $prefix . '.' . $key : $key;

            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $newKey));
            } else {
                $result[$newKey] = $value;
            }
        }

        return $result;
    }
}
