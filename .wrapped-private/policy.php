<?php
declare(strict_types=1);
function escaped(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function attributeValues(array $attributes, array $names): array {
    $values = [];
    foreach ($names as $name) {
        foreach (($attributes[$name] ?? []) as $value) {
            if (is_string($value)) { $values[] = $value; }
        }
    }
    return array_values(array_unique($values));
}
function workgroupAllowed(array $groups, string $required): bool {
    return $required === '' || in_array($required, $groups, true);
}
function liveSession(array $session, int $now): bool {
    return isset($session['identity'], $session['expires']) && is_array($session['identity']) && $session['expires'] > $now;
}
function pendingRequestValid(array $pending, int $now): bool {
    return isset($pending['id'], $pending['created']) && is_string($pending['id']) && $pending['id'] !== ''
        && $pending['created'] <= $now && $pending['created'] > $now - 600;
}
