<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

/** A setting with one entry on each line, where # starts a comment. */
class Lines
{
    /** @return list<string> */
    public static function of(string $text): array
    {
        $entries = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line !== '') {
                $entries[] = $line;
            }
        }
        return $entries;
    }
}
