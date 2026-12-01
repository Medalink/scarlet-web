<?php

namespace App\Support\Discord;

/**
 * A Discord webhook address: `https://discord.com/api/webhooks/{id}/{token}`. A `ptb.` or `canary.` address, which the
 * Discord clients of those builds copy, is read as the same address on `discord.com`. The token never leaves `url()`.
 */
final readonly class WebhookUrl
{
    public const array HOSTS = ['discord.com', 'discordapp.com'];

    public const string PATH = '/api/webhooks/';

    private const string CLIENT_ORIGIN = '#^https://(?:ptb|canary)\.discord\.com(?=/)#';

    private const string PATTERN = '#^(?<origin>https://[a-z.]+|http://[a-z0-9.-]+(?::\d+)?)'.self::PATH.'(?<id>\d{15,25})/(?<token>[A-Za-z0-9_-]{20,128})$#';

    private function __construct(public string $origin, public string $id, private string $token) {}

    public static function parse(string $value): ?self
    {
        $value = preg_replace(self::CLIENT_ORIGIN, 'https://discord.com', trim($value)) ?? '';
        if (! preg_match(self::PATTERN, $value, $match)) {
            return null;
        }

        return self::allowed($match['origin']) ? new self($match['origin'], $match['id'], $match['token']) : null;
    }

    public function url(): string
    {
        return $this->origin.self::PATH.$this->id.'/'.$this->token;
    }

    /** The address with the token hidden, for the page and the logs. */
    public function masked(): string
    {
        return $this->origin.self::PATH.$this->id.'/••••••••';
    }

    private static function allowed(string $origin): bool
    {
        foreach (self::HOSTS as $host) {
            if ($origin === 'https://'.$host) {
                return true;
            }
        }

        $local = config('scarlet.discord.local_origin');

        return app()->environment('local') && is_string($local) && $local !== '' && $origin === rtrim($local, '/');
    }
}
