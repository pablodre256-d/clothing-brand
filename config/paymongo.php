<?php
declare(strict_types=1);

class PayMongoConfigurationException extends RuntimeException
{
}

class PayMongoApiException extends RuntimeException
{
}

/**
 * Return server-side PayMongo credentials for test or live requests.
 *
 * @return array{secret_key: string, webhook_secret: string}
 */
function paymongo_credentials(): array
{
    $config = require __DIR__ . '/app.php';
    $credentials = $config['paymongo'];

    if (
        (!str_starts_with($credentials['secret_key'], 'sk_test_')
            && !str_starts_with($credentials['secret_key'], 'sk_live_'))
        || strlen($credentials['secret_key']) <= 8
        || str_contains($credentials['secret_key'], 'replace_with')
    ) {
        throw new PayMongoConfigurationException(
            'Set PAYMONGO_SECRET_KEY to a PayMongo test or live secret key in config/local.php or the server environment.'
        );
    }

    if (
        trim($credentials['webhook_secret']) === ''
        || str_contains($credentials['webhook_secret'], 'replace_with')
    ) {
        throw new PayMongoConfigurationException(
            'Set PAYMONGO_WEBHOOK_SECRET in config/local.php or the server environment.'
        );
    }

    return $credentials;
}

/**
 * Create a hosted checkout session with the PayMongo API.
 *
 * @return array{id: string, checkout_url: string}
 */
function create_paymongo_checkout_session(array $attributes): array
{
    $credentials = paymongo_credentials();
    $requestBody = json_encode(
        ['data' => ['attributes' => $attributes]],
        JSON_THROW_ON_ERROR
    );
    $curl = curl_init('https://api.paymongo.com/v2/checkout_sessions');

    if ($curl === false) {
        throw new PayMongoApiException('Unable to initialize the PayMongo API request.');
    }

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => $credentials['secret_key'] . ':',
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $requestBody,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    $responseBody = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($responseBody === false) {
        throw new PayMongoApiException('PayMongo request failed: ' . $curlError);
    }

    try {
        $response = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new PayMongoApiException('PayMongo returned an invalid response.', 0, $exception);
    }

    if ($httpStatus < 200 || $httpStatus >= 300) {
        throw new PayMongoApiException('PayMongo returned HTTP status ' . $httpStatus . '.');
    }

    $sessionData = is_array($response) ? ($response['data'] ?? null) : null;
    $sessionAttributes = is_array($sessionData) ? ($sessionData['attributes'] ?? null) : null;
    $sessionId = is_array($sessionData) ? ($sessionData['id'] ?? null) : null;
    $checkoutUrl = is_array($sessionAttributes) ? ($sessionAttributes['checkout_url'] ?? null) : null;
    $urlParts = is_string($checkoutUrl) ? parse_url($checkoutUrl) : false;

    if (
        !is_string($sessionId)
        || !preg_match('/\Acs_[A-Za-z0-9_-]+\z/', $sessionId)
        || !is_array($urlParts)
        || ($urlParts['scheme'] ?? '') !== 'https'
        || ($urlParts['host'] ?? '') !== 'checkout.paymongo.com'
    ) {
        throw new PayMongoApiException('PayMongo response did not contain a valid checkout session URL.');
    }

    return ['id' => $sessionId, 'checkout_url' => $checkoutUrl];
}

/**
 * Verify a PayMongo webhook using the raw request body and configured key mode.
 */
function verify_paymongo_webhook_signature(string $rawBody, ?string $signatureHeader): bool
{
    if ($signatureHeader === null || $signatureHeader === '') {
        return false;
    }

    $parts = [];
    foreach (explode(',', $signatureHeader) as $part) {
        $pair = explode('=', trim($part), 2);

        if (count($pair) === 2) {
            $parts[$pair[0]] = $pair[1];
        }
    }

    $credentials = paymongo_credentials();
    $timestamp = $parts['t'] ?? '';
    $signatureType = str_starts_with($credentials['secret_key'], 'sk_live_') ? 'li' : 'te';
    $signature = $parts[$signatureType] ?? '';

    if (
        !preg_match('/\A[0-9]+\z/', $timestamp)
        || !preg_match('/\A[a-f0-9]{64}\z/i', $signature)
    ) {
        return false;
    }

    $expectedSignature = hash_hmac(
        'sha256',
        $timestamp . '.' . $rawBody,
        $credentials['webhook_secret']
    );

    return hash_equals(strtolower($expectedSignature), strtolower($signature));
}
