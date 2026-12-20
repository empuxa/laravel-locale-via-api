<?php

use Empuxa\LocaleViaApi\Controllers\FlattensTranslations;

require_once __DIR__ . '/../src/Controllers/FlattensTranslations.php';

$loader = new class
{
    use FlattensTranslations {
        flattenGroups as public flatten;
    }
};

$groups = [
    'messages.auth' => ['title' => 'B', 'extra' => 'Extra'],
    'messages'      => ['auth' => ['title' => 'A']],
];

foreach ([$groups, array_reverse($groups)] as $input) {
    if ($loader->flatten($input) !== ['messages.auth.title' => 'A', 'messages.auth.extra' => 'Extra']) {
        throw new RuntimeException('Unexpected flattened translation precedence.');
    }
}
