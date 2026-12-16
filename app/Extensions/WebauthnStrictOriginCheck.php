<?php

namespace App\Extensions;

use Closure;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidation;
use Laragear\WebAuthn\Attestation\Validator\AttestationValidation;
use Laragear\WebAuthn\SharedPipes\CheckRelyingPartyIdContained;

/**
 * Replaces the Laragear origin check, which accepts any host that is a child of
 * the relying party ID (*.rp-id). Here the origin sent by the client must exactly
 * match the application origin or one of the origins explicitly configured.
 *
 * Bound in the container in place of both the assertion and attestation pipes.
 */
class WebauthnStrictOriginCheck extends CheckRelyingPartyIdContained
{
    /**
     * Handle the incoming WebAuthn Ceremony Validation.
     *
     * @throws \Laragear\WebAuthn\Exceptions\AssertionException
     * @throws \Laragear\WebAuthn\Exceptions\AttestationException
     */
    public function handle(AttestationValidation|AssertionValidation $validation, Closure $next) : mixed
    {
        $origin = $validation->clientDataJson->origin;

        if (empty($origin)) {
            static::throw($validation, 'Response has an empty origin.');
        }

        $url = $this->toUrlArray($origin);

        if ($url && $this->originUrlIsUnsecure($url)) {
            static::throw($validation, 'Response origin not made from a secure server (localhost or HTTPS).');
        }

        $normalizedOrigin = $url ? $this->normalizeOrigin($origin) : $origin;

        if (! in_array($normalizedOrigin, $this->allowedOrigins(), true)) {
            static::throw($validation, 'Response origin not allowed for this app.');
        }

        return $next($validation);
    }

    /**
     * Build the exhaustive list of accepted origins, normalized as scheme://host[:port].
     *
     * Non-URL entries (i.e. native app identifiers) are kept as is.
     *
     * @return string[]
     */
    protected function allowedOrigins() : array
    {
        $origins = $this->config->get('webauthn.origins') ?: [];

        if (is_string($origins)) {
            $origins = explode(',', $origins);
        }

        $relyingPartyId = $this->config->get('webauthn.relying_party.id');

        $entries = array_filter(array_map('trim', [
            (string) $this->config->get('app.url'),
            (string) $relyingPartyId,
            ...$origins,
        ]));

        $allowed = [];

        foreach ($entries as $entry) {
            if ($this->toUrlArray($entry)) {
                $allowed[] = $this->normalizeOrigin($entry);

                continue;
            }

            // A bare host is considered as an HTTPS origin, the raw value is also kept
            // to match origins that are not URLs.
            $allowed[] = $this->normalizeOrigin('https://' . $entry) ?: $entry;
            $allowed[] = $entry;
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Reduce a URL to its lowercase origin: scheme://host[:port], omitting the default port.
     */
    protected function normalizeOrigin(string $url) : string
    {
        $parts = parse_url($url);

        if (! $parts || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        $scheme = strtolower($parts['scheme']);
        $port   = $parts['port'] ?? null;

        if ($port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            return $scheme . '://' . strtolower($parts['host']);
        }

        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }
}
