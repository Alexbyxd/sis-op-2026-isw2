<?php

use Illuminate\Support\Facades\Storage;

/*
 * The production .env sets FILESYSTEM_DISK=s3 to store uploads in Cloudflare
 * R2. Laravel resolves the "s3" disk through the Flysystem AWS adapter, which
 * is not part of the framework and must be installed explicitly: without it
 * every upload would fail at runtime with a missing class.
 */

test('the s3 flysystem adapter required by the r2 disk is installed', function () {
    expect(class_exists(League\Flysystem\AwsS3V3\AwsS3V3Adapter::class))->toBeTrue()
        ->and(class_exists(Aws\S3\S3Client::class))->toBeTrue();
});

test('resolves the s3 disk with an r2 style configuration', function () {
    config()->set('filesystems.disks.s3', [
        'driver' => 's3',
        'key' => 'test-key',
        'secret' => 'test-secret',
        'region' => 'auto',
        'bucket' => 'test-bucket',
        'endpoint' => 'https://accountid.r2.cloudflarestorage.com',
        'use_path_style_endpoint' => false,
        'throw' => false,
        'report' => false,
    ]);

    expect(Storage::disk('s3'))->not->toBeNull();
});
