<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class NavigationCache
{
    private static function scope(): array
    {
        global $config;
        return [
            1,
            rtrim((string) parse_url($config['http_home_url'], PHP_URL_PATH), '/'),
            $config['skin'],
            \DLELanguage::Get()['code'] ?? '',
        ];
    }

    public static function save(array $input, array $ctx, ?string $version = null): string
    {
        unset($input['page']);
        ksort($input);
        if (!preg_match('/"this"|:this"/', json_encode($input))) {
            $ctx = [];
        }
        $data = ['input' => $input, 'ctx' => $ctx, 'scope' => self::scope(), 'version' => $version];
        $key = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $data['until'] = time() + 86400;
        try {
            create_cache('bpnav', json_encode($data, JSON_THROW_ON_ERROR), $key, false, '1d');
        } catch (\Throwable) {
            return '';
        }
        return $key;
    }

    public static function read(string $key): ?array
    {
        if (empty($GLOBALS['config']['allow_cache']) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
            return null;
        }
        $data = json_decode((string) dle_cache('bpnav', $key, false, '1d'), true);
        if (
            ($data['scope'] ?? null) !== self::scope() ||
            ($data['until'] ?? 0) <= time() ||
            !is_array($data['input'] ?? null) ||
            !is_array($data['ctx'] ?? null) ||
            empty($data['input']['nav'])
        ) {
            return null;
        }
        $payload = $data;
        unset($payload['until']);
        if (hash('sha256', json_encode($payload)) !== $key) {
            return null;
        }
        return $data;
    }
}
