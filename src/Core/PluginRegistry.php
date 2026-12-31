<?php
declare(strict_types=1);

namespace SyntaxPay\Core;

final class PluginRegistry
{
    /** @var array<string, array{meta: array, plugin: PaymentPlugin}>|null */
    private static ?array $plugins = null;

    /** @return array<string, array{meta: array, plugin: PaymentPlugin}> */
    public static function all(): array
    {
        if (self::$plugins !== null) {
            return self::$plugins;
        }
        self::$plugins = [];
        $base = dirname(__DIR__, 2) . '/plugins';
        foreach (glob($base . '/*/plugin.json') ?: [] as $jsonFile) {
            $meta = json_decode((string) file_get_contents($jsonFile), true);
            if (!is_array($meta) || empty($meta['id']) || empty($meta['class']) || empty($meta['file'])) {
                continue;
            }
            $classFile = dirname($jsonFile) . '/' . $meta['file'];
            if (!is_file($classFile)) {
                continue;
            }
            require_once $classFile;
            $class = (string) $meta['class'];
            if (!class_exists($class)) {
                continue;
            }
            $plugin = new $class();
            if ($plugin instanceof PaymentPlugin) {
                self::$plugins[(string) $meta['id']] = ['meta' => $meta, 'plugin' => $plugin];
            }
        }
        return self::$plugins;
    }

    public static function get(string $id): ?PaymentPlugin
    {
        return self::all()[$id]['plugin'] ?? null;
    }

    public static function meta(string $id): ?array
    {
        return self::all()[$id]['meta'] ?? null;
    }

    public static function exists(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    /**
     * Detect the method from the SMS body alone (admin Paste SMS).
     * Exact-format parsers (bKash, Nagad) are tried first; the generic
     * Rocket/Upay parsers only run when neither matches, and if both
     * generic parsers match the result is ambiguous and must go to
     * manual review instead of being guessed.
     *
     * @return array{plugin: ?PaymentPlugin, parsed: ?ParsedSms, ambiguous: bool}
     */
    public static function detect(string $body): array
    {
        $ignored = null;
        foreach (['bkash', 'nagad'] as $id) {
            $plugin = self::get($id);
            if ($plugin === null) {
                continue;
            }
            $parsed = $plugin->parseSms('', $body);
            if ($parsed !== null && $parsed->type === 'received') {
                return ['plugin' => $plugin, 'parsed' => $parsed, 'ambiguous' => false];
            }
            if ($parsed !== null && $ignored === null) {
                $ignored = ['plugin' => $plugin, 'parsed' => $parsed, 'ambiguous' => false];
            }
        }
        $matches = [];
        foreach (self::all() as $id => $entry) {
            if ($id === 'bkash' || $id === 'nagad') {
                continue;
            }
            $parsed = $entry['plugin']->parseSms('', $body);
            if ($parsed !== null && $parsed->type === 'received') {
                $matches[] = ['plugin' => $entry['plugin'], 'parsed' => $parsed, 'ambiguous' => false];
            } elseif ($parsed !== null && $ignored === null) {
                $ignored = ['plugin' => $entry['plugin'], 'parsed' => $parsed, 'ambiguous' => false];
            }
        }
        if (count($matches) === 1) {
            return $matches[0];
        }
        if (count($matches) > 1) {
            return ['plugin' => null, 'parsed' => null, 'ambiguous' => true];
        }
        return $ignored ?? ['plugin' => null, 'parsed' => null, 'ambiguous' => false];
    }

    /** Find the plugin that claims this SMS sender ID, if any. */
    public static function bySender(string $sender): ?PaymentPlugin
    {
        foreach (self::all() as $entry) {
            $ids = array_merge($entry['plugin']->senderIds(), (array) ($entry['meta']['sender_ids'] ?? []));
            foreach ($ids as $id) {
                if (strcasecmp((string) $id, $sender) === 0) {
                    return $entry['plugin'];
                }
            }
        }
        return null;
    }
}
