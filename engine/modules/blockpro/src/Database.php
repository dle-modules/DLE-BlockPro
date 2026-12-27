<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Database
{
    public static function quote(string $value): string
    {
        return "'" . $GLOBALS['db']->safesql($value) . "'";
    }
}
