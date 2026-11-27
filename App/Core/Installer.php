<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Installer – interactive .env setup run by Composer.
 *
 * Runs after `composer create-project` and on demand with `composer configure`.
 * Every question has a default; pressing Enter (or running Composer with
 * --no-interaction) accepts it, so the result always works out of the box.
 */
final class Installer
{
    public const DEFAULTS = [
        'APP_ENV' => 'production',
        'APP_DEFAULT_LANG' => 'en',
        'APP_LANGS' => 'en',
    ];

    private const ENVIRONMENTS = ['production', 'development'];

    /**
     * Composer callback for post-create-project-cmd.
     *
     * @param \Composer\Script\Event $event
     */
    public static function postCreateProject($event): void
    {
        self::run($event->getIO(), self::projectRoot(), false);
    }

    /**
     * Composer callback for `composer configure`.
     *
     * @param \Composer\Script\Event $event
     */
    public static function configure($event): void
    {
        self::run($event->getIO(), self::projectRoot(), true);
    }

    /**
     * @param \Composer\IO\IOInterface $io
     */
    public static function run($io, string $root, bool $askBeforeOverwrite): void
    {
        $envFile = $root . '/.env';

        if (is_file($envFile) && $askBeforeOverwrite) {
            if (!$io->isInteractive() || !$io->askConfirmation('<question>.env already exists. Overwrite it? [y/N]</question> ', false)) {
                $io->write('Keeping the existing .env.');
                return;
            }
        }

        $config = $io->isInteractive() ? self::ask($io) : self::DEFAULTS;

        file_put_contents($envFile, self::render($config));
        $io->write('<info>.env written</info> (APP_ENV=' . $config['APP_ENV'] . ', languages: ' . $config['APP_LANGS'] . ').');
        $io->write('Change it any time in .env or run <comment>composer configure</comment>.');
    }

    /**
     * @param \Composer\IO\IOInterface $io
     * @return array<string, string>
     */
    private static function ask($io): array
    {
        $io->write(['', '<info>GluonFW setup</info> — press Enter to accept the value in brackets.', '']);

        $config = [];

        $config['APP_ENV'] = $io->askAndValidate(
            'Environment (production/development) [' . self::DEFAULTS['APP_ENV'] . ']: ',
            static fn ($value) => self::validateEnvironment($value),
            null,
            self::DEFAULTS['APP_ENV']
        );

        $config['APP_DEFAULT_LANG'] = $io->askAndValidate(
            'Default language [' . self::DEFAULTS['APP_DEFAULT_LANG'] . ']: ',
            static fn ($value) => self::validateLanguage($value),
            null,
            self::DEFAULTS['APP_DEFAULT_LANG']
        );

        $config['APP_LANGS'] = $io->askAndValidate(
            'Available languages, comma separated [' . $config['APP_DEFAULT_LANG'] . ']: ',
            static fn ($value) => self::validateLanguageList($value, $config['APP_DEFAULT_LANG']),
            null,
            $config['APP_DEFAULT_LANG']
        );

        if ($io->askConfirmation('Configure a database? [y/N] ', false)) {
            $config['DB.HOST'] = (string) $io->ask('  Host [localhost]: ', 'localhost');
            $config['DB.NAME'] = (string) $io->askAndValidate(
                '  Database name: ',
                static fn ($value) => self::validateRequired($value, 'Database name'),
                null,
                ''
            );
            $config['DB.USER'] = (string) $io->ask('  User [root]: ', 'root');
            $config['DB.PASS'] = (string) ($io->askAndHideAnswer('  Password (hidden, Enter for none): ') ?? '');
        }

        return $config;
    }

    public static function validateEnvironment(mixed $value): string
    {
        $value = strtolower(trim((string) $value));
        $value = match ($value) {
            'prod' => 'production',
            'dev' => 'development',
            default => $value,
        };

        if (!in_array($value, self::ENVIRONMENTS, true)) {
            throw new \InvalidArgumentException('Enter production or development.');
        }

        return $value;
    }

    /**
     * Language code: two or three lowercase letters, optionally with a region (en, sk, pt-BR).
     */
    public static function validateLanguage(mixed $value): string
    {
        $value = trim((string) $value);

        if (!preg_match('/^([a-zA-Z]{2,3})(?:[-_]([a-zA-Z]{2}))?$/', $value, $m)) {
            throw new \InvalidArgumentException("\"$value\" is not a language code (e.g. en, sk, pt-BR).");
        }

        return strtolower($m[1]) . (isset($m[2]) ? '-' . strtoupper($m[2]) : '');
    }

    /**
     * Comma separated codes; duplicates are dropped and the default language is always included first.
     */
    public static function validateLanguageList(mixed $value, string $default): string
    {
        $codes = [$default];

        foreach (explode(',', (string) $value) as $part) {
            if (trim($part) !== '') {
                $codes[] = self::validateLanguage($part);
            }
        }

        return implode(',', array_values(array_unique($codes)));
    }

    public static function validateRequired(mixed $value, string $label): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            throw new \InvalidArgumentException("$label is required.");
        }

        return $value;
    }

    /**
     * @param array<string, string> $config
     */
    public static function render(array $config): string
    {
        $config += self::DEFAULTS;

        $out = "# Generated by the GluonFW installer. Run `composer configure` to change it.\n\n";
        $out .= "# production hides error details, development shows them\n";
        $out .= 'APP_ENV=' . self::quote($config['APP_ENV']) . "\n";
        $out .= 'APP_DEFAULT_LANG=' . self::quote($config['APP_DEFAULT_LANG']) . "\n";
        $out .= "# Available languages, comma separated\n";
        $out .= 'APP_LANGS=' . self::quote($config['APP_LANGS']) . "\n\n";
        $out .= "# HSTS value sent over HTTPS. Default: max-age=31536000. Use off to disable it.\n";
        $out .= "# APP_HSTS=max-age=31536000; includeSubDomains\n\n";
        $out .= "# Database (only if using Model)\n";

        foreach (['HOST', 'NAME', 'USER', 'PASS'] as $key) {
            $out .= isset($config['DB.' . $key])
                ? 'DB.' . $key . '=' . self::quote($config['DB.' . $key]) . "\n"
                : '# DB.' . $key . "=\n";
        }

        return $out;
    }

    /**
     * Quotes values the .env loader would otherwise misread (spaces, quotes, #, empty edge cases).
     */
    private static function quote(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.,:\/@-]*$/', $value) ? $value : '"' . $value . '"';
    }

    private static function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }
}
