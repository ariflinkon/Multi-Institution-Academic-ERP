<?php

namespace App\Support;

use App\Exceptions\Refused;
use App\Models\Group;
use App\Models\Member;
use App\Models\Record;
use App\Models\Student;

/** Checks what is written into a register against the fields of its kind (App\Support\Kinds). */
class Fields
{
    /** @param array<string, mixed> $data @return array<string, mixed> only the fields of the kind, each in its right form */
    public static function clean(string $kind, array $data): array
    {
        $good = [];
        $bad = [];
        foreach (Kinds::fields($kind) as $f) {
            $v = $data[$f['name']] ?? null;
            if ($v === null || $v === '' || $v === []) {
                $f['need'] && $bad[] = $f['label'];

                continue;
            }
            $x = self::one($f, $v);
            $x === null ? $bad[] = $f['label'] : $good[$f['name']] = $x;
        }
        $bad && throw new Refused('INVALID', 'ঠিকভাবে পূরণ করুন: '.implode(', ', $bad), 'Please check: '.implode(', ', $bad));

        return $good;
    }

    /** @param array{type: string, options: list<string>} $f */
    private static function one(array $f, mixed $v): mixed
    {
        $uuid = fn ($x): bool => is_string($x) && preg_match('/^[0-9a-f-]{36}$/', $x) === 1;
        $list = fn ($x): ?array => is_array($x) && collect($x)->every($uuid) ? array_values($x) : null;
        if (str_starts_with($f['type'], 'record.')) {
            return $uuid($v) && Record::where('kind', substr($f['type'], 7))->where('uuid', $v)->exists() ? $v : null;
        }

        return match ($f['type']) {
            'text' => is_scalar($v) ? mb_substr(trim((string) $v), 0, 300) : null,
            'long', 'math' => is_scalar($v) ? mb_substr(trim((string) $v), 0, 6000) : null,
            'int' => is_numeric($v) ? (int) $v : null,
            'num' => is_numeric($v) ? $v + 0 : null,
            'money' => is_numeric($v) ? (int) round($v) : null,
            'stars' => is_numeric($v) && $v >= 1 && $v <= 5 ? (int) $v : null,
            'yes' => (bool) $v,
            'date' => is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null,
            'month' => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : null,
            'time' => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null,
            'datetime' => is_string($v) && preg_match('/^\d{4}-\d\d-\d\dT([01]\d|2[0-3]):[0-5]\d/', $v) ? substr($v, 0, 16) : null,
            'phone' => Phone::clean((string) $v),
            'link' => is_string($v) && preg_match('#^https://[^\s<>"]{4,400}$#', $v) ? $v : null,
            'choice' => in_array((string) $v, $f['options'], true) ? (string) $v : null,
            'file' => $uuid($v) ? $v : null,
            'student' => $uuid($v) && Student::where('uuid', $v)->exists() ? $v : null,
            'group' => $uuid($v) && Group::where('uuid', $v)->exists() ? $v : null,
            'member' => $uuid($v) && Member::where('uuid', $v)->exists() ? $v : null,
            'fund' => $v === 'general' || ($uuid($v) && Record::where('kind', 'fund')->where('uuid', $v)->exists()) ? $v : null,
            'students', 'members' => $list($v),
            'audience' => is_array($v) && in_array($v['type'] ?? null, ['all', 'groups', 'students', 'due', 'staff'], true) ? ['type' => $v['type'], 'ids' => $list($v['ids'] ?? []) ?? []] : null,
            // Rows a person adds one after the other: talks with a lead, medicine given, stops of a route.
            'rows', 'stops' => is_array($v) ? array_values(array_map(fn ($r): array => array_map(fn ($c) => is_scalar($c) || $c === null ? (is_string($c) ? mb_substr($c, 0, 500) : $c) : null, (array) $r), array_slice($v, 0, 200))) : null,
            default => null,
        };
    }
}
