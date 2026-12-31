<?php

declare(strict_types=1);

namespace App\Integrations\Aws;

use Aws\SecretsManager\SecretsManagerClient;

class AwsSecretsManager
{
    public function __construct(private readonly ?SecretsManagerClient $client = null) {}

    public function get(string $secretArn, ?string $version = null): array
    {
        if ($this->client === null) {
            throw new \RuntimeException('AWS Secrets Manager is not configured.');
        }

        $parameters = ['SecretId' => $secretArn];
        if ($version) {
            $parameters['VersionId'] = $version;
        }

        $response = $this->client->getSecretValue($parameters);
        $secretString = $response['SecretString'] ?? null;
        if (! is_string($secretString)) {
            throw new \RuntimeException('The secret does not contain a text value.');
        }

        $value = json_decode($secretString, true);

        return is_array($value) ? $value : ['value' => $secretString];
    }
}
