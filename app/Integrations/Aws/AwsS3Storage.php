<?php

declare(strict_types=1);

namespace App\Integrations\Aws;

use Aws\S3\S3Client;

class AwsS3Storage
{
    public function __construct(private readonly ?S3Client $client = null) {}

    public function signedUrl(string $bucket, string $key, int $minutes = 10): string
    {
        if (! $this->client) {
            throw new \RuntimeException('AWS S3 is not configured.');
        }

        $command = $this->client->getCommand('GetObject', ['Bucket' => $bucket, 'Key' => $key]);

        return (string) $this->client->createPresignedRequest($command, "+{$minutes} minutes")->getUri();
    }

    public function putObject(string $bucket, string $key, string $body, string $contentType, string $kmsKeyArn): array
    {
        if (! $this->client) {
            throw new \RuntimeException('AWS S3 is not configured.');
        }

        return $this->client->putObject([
            'Bucket' => $bucket,
            'Key' => $key,
            'Body' => $body,
            'ContentType' => $contentType,
            'ServerSideEncryption' => 'aws:kms',
            'SSEKMSKeyId' => $kmsKeyArn,
        ])->toArray();
    }
}
