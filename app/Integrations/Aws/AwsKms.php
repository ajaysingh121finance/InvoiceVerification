<?php

declare(strict_types=1);

namespace App\Integrations\Aws;

use Aws\Kms\KmsClient;

class AwsKms
{
    public function __construct(private readonly ?KmsClient $client = null) {}

    public function encrypt(string $plaintext, string $keyId): string
    {
        if (! $this->client) {
            throw new \RuntimeException('AWS KMS is not configured.');
        }

        $response = $this->client->encrypt([
            'KeyId' => $keyId,
            'Plaintext' => $plaintext,
        ]);

        return base64_encode((string) $response['CiphertextBlob']);
    }

    public function decrypt(string $ciphertext, string $keyId): string
    {
        if (! $this->client) {
            throw new \RuntimeException('AWS KMS is not configured.');
        }

        $response = $this->client->decrypt([
            'KeyId' => $keyId,
            'CiphertextBlob' => base64_decode($ciphertext, true) ?: '',
        ]);

        return (string) $response['Plaintext'];
    }
}
