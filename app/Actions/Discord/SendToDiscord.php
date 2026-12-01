<?php

namespace App\Actions\Discord;

use App\Support\Discord\SendOutcome;
use App\Support\Discord\SendResult;
use App\Support\Discord\WebhookUrl;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SendToDiscord
{
    /**
     * Post one body to a webhook, with short timeouts and no redirects. Every answer is an outcome; the exception of a
     * failed connection is not passed on, since its message names the address and the address holds the token.
     * A failure before a connection was made is `Unavailable`. Any other, such as a timeout after the request went out,
     * is `Uncertain`: Discord may have posted. So is a `RequestException`, which holds the response and the address.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handle(WebhookUrl $address, array $payload): SendResult
    {
        try {
            $response = Http::timeout((int) config('scarlet.discord.request_seconds'))
                ->connectTimeout((int) config('scarlet.discord.connect_seconds'))
                ->withoutRedirecting()
                ->withUserAgent((string) config('scarlet.discord.user_agent'))
                ->asJson()
                ->post($address->url(), $payload);
        } catch (ConnectionException $e) {
            return new SendResult($e->getPrevious() instanceof ConnectException ? SendOutcome::Unavailable : SendOutcome::Uncertain);
        } catch (RequestException) {
            return new SendResult(SendOutcome::Uncertain);
        }

        return $this->answer($response);
    }

    private function answer(Response $response): SendResult
    {
        $status = $response->status();

        return match (true) {
            $response->successful() => new SendResult(SendOutcome::Sent, $status),
            $status === 429 => new SendResult(SendOutcome::RateLimited, $status, $this->wait($response)),
            $status === 401, $status === 404 => new SendResult(SendOutcome::Gone, $status),
            $status >= 500 => new SendResult(SendOutcome::Unavailable, $status),
            default => new SendResult(SendOutcome::Rejected, $status),
        };
    }

    private function wait(Response $response): int
    {
        $seconds = $response->header('Retry-After') !== '' ? (float) $response->header('Retry-After') : (float) $response->json('retry_after', 1);

        return max(1, min((int) ceil($seconds), (int) config('scarlet.discord.retry_after_cap_seconds')));
    }
}
