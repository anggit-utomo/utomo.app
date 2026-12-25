<?php

declare(strict_types=1);

namespace App\StudioSql\Support;

use App\StudioSql\Exception\StudioSqlException;

/**
 * Ensures user-authored SQL contains at most one top-level statement, ignoring semicolons
 * inside single/double quotes, comments, and dollar-quoted blocks.
 */
class SingleStatementSqlGuard
{
    public static function assertSingleStatement(string $sql): string
    {
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inLineComment = false;
        $blockCommentDepth = 0;
        $dollarTag = null;
        $seenSemicolon = false;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($blockCommentDepth > 0) {
                if ($ch === '/' && $next === '*') {
                    $blockCommentDepth++;
                    $i++;
                } elseif ($ch === '*' && $next === '/') {
                    $blockCommentDepth--;
                    $i++;
                }
                continue;
            }

            if ($dollarTag !== null) {
                if ($ch === '$' && substr($sql, $i, strlen($dollarTag)) === $dollarTag) {
                    $i += strlen($dollarTag) - 1;
                    $dollarTag = null;
                }
                continue;
            }

            if ($inSingle) {
                if ($ch === "'" && $next === "'") {
                    $i++;
                } elseif ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($inDouble) {
                if ($ch === '"' && $next === '"') {
                    $i++;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }

            if ($seenSemicolon && !ctype_space($ch)) {
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $blockCommentDepth = 1;
                    $i++;
                    continue;
                }

                throw StudioSqlException::multiStatementDenied();
            }

            if ($ch === '-' && $next === '-') {
                $inLineComment = true;
                $i++;
                continue;
            }

            if ($ch === '/' && $next === '*') {
                $blockCommentDepth = 1;
                $i++;
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
                continue;
            }

            if ($ch === '$' && preg_match('/^\$[a-zA-Z_0-9]*\$/', substr($sql, $i), $m) === 1) {
                $dollarTag = $m[0];
                $i += strlen($dollarTag) - 1;
                continue;
            }

            if ($ch === ';') {
                $seenSemicolon = true;
            }
        }

        return $sql;
    }
}
