<?php
declare(strict_types=1);
namespace BlockPro;

defined('DATALIFEENGINE') || exit();

final class Templates implements \Fenom\ProviderInterface
{
    private array $files = [];
    public array $sources = [];

    public function __construct(string $skin)
    {
        Options::check((bool) preg_match('/^[\w.-]+$/uD', $skin) && !str_contains($skin, '..'), 'skin');
        foreach (
            [__DIR__ . '/../templates' => 'Комплект', ROOT_DIR . "/templates/$skin/blockpro" => 'Тема']
            as $dir => $label
        ) {
            if (is_link($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.tpl') ?: [] as $path) {
                if (is_link($path) || !is_file($path)) {
                    continue;
                }
                $this->files[basename($path)] = $path;
                $this->sources[basename($path, '.tpl')] = $label;
            }
        }
    }
    public function fingerprint(): string
    {
        $versions = [];
        foreach ($this->files as $name => $file) {
            $versions[$name] = [$file, filemtime($file), hash_file('sha256', $file)];
        }
        return hash('sha256', serialize($versions));
    }
    public function templateExists(string $tpl): bool
    {
        return isset($this->files[$tpl]);
    }
    public function getSource(string $tpl, ?float &$time): string
    {
        $time = $this->getLastModified($tpl);
        return file_get_contents($this->files[$tpl]);
    }
    public function getLastModified(string $tpl): float
    {
        if (!$this->templateExists($tpl)) {
            throw new \RuntimeException('Нет шаблона ' . $tpl);
        }
        return filemtime($this->files[$tpl]);
    }
    public function verify(array $templates): bool
    {
        foreach ($templates as $tpl => $time) {
            if (!$this->templateExists($tpl) || $time != $this->getLastModified($tpl)) {
                return false;
            }
        }
        return true;
    }
    public function getList(): iterable
    {
        return array_keys($this->files);
    }
}
