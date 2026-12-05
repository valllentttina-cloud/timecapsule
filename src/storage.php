<?php

use Aws\S3\S3Client;

function storage_client(): S3Client
{
    static $client = null;

    return $client ??= new S3Client([
        'version' => 'latest',
        'region' => config('AWS_REGION', 'eu-north-1'),
    ]);
}

function storage_object(string $storedName): array
{
    $bucket = config('S3_BUCKET', '');
    if ($bucket === '') {
        throw new RuntimeException('S3_BUCKET is required.');
    }

    return [
        'Bucket' => $bucket,
        'Key' => 'uploads/' . basename($storedName),
    ];
}

function storage_save(array $uploadedFile, string $extension): string
{
    $path = $uploadedFile['tmp_name'];
    if (!is_uploaded_file($path)) {
        throw new RuntimeException('Could not read the uploaded file.');
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
    storage_client()->putObject(storage_object($storedName) + [
        'SourceFile' => $path,
        'ContentType' => mime_content_type($path) ?: 'application/octet-stream',
    ]);

    return $storedName;
}

function storage_delete(?string $storedName): void
{
    if ($storedName === null || $storedName === '') {
        return;
    }

    storage_client()->deleteObject(storage_object($storedName));
}

function storage_stream(string $storedName, string $mime, string $downloadName, string $disposition): void
{
    $asciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $downloadName);
    $contentDisposition = sprintf(
        '%s; filename="%s"; filename*=UTF-8\'\'%s',
        $disposition,
        $asciiName,
        rawurlencode($downloadName)
    );

    $client = storage_client();
    $command = $client->getCommand('GetObject', storage_object($storedName) + [
        'ResponseContentType' => $mime,
        'ResponseContentDisposition' => $contentDisposition,
    ]);
    $request = $client->createPresignedRequest($command, '+5 minutes');

    header('Cache-Control: no-store');
    header('Location: ' . (string) $request->getUri(), true, 302);
}
