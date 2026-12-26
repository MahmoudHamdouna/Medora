<?php

namespace Tests\Feature;

use Aws\MockHandler;
use Aws\Result;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;

class UploadStorageTest extends TestCase
{
    public function test_private_s3_uploads_use_distinct_paths_and_a_path_style_endpoint(): void
    {
        $server = $_SERVER;
        $env = $_ENV;
        try {
            foreach ([
                'MEDORA_UPLOADS_DISK' => 's3',
                'MEDORA_S3_ENDPOINT' => 'https://storage.example.test',
                'MEDORA_S3_REGION' => 'eu-central-1',
                'MEDORA_S3_BUCKET' => 'test-uploads',
                'MEDORA_S3_KEY' => 'test',
                'MEDORA_S3_SECRET' => 'test',
            ] as $key => $value) {
                $_SERVER[$key] = $_ENV[$key] = $value;
            }
            $config = require config_path('filesystems.php');
        } finally {
            $_SERVER = $server;
            $_ENV = $env;
        }

        foreach ([
            'photos' => ['private/doctor-photos/photo.webp', 'private/doctor-photos/photo.webp'],
            'credentials' => ['license.enc', 'private/credentials/license.enc'],
        ] as $disk => [$path, $object]) {
            $settings = $config['disks'][$disk];
            $this->assertSame('s3', $settings['driver']);
            $this->assertTrue($settings['throw']);
            $this->assertSame('private', $settings['visibility']);
            $handler = new MockHandler([new Result(['ETag' => 'mock'])]);
            $storage = Storage::build($settings + ['handler' => $handler]);
            $this->assertTrue($storage->put($path, 'synthetic'));
            $request = $handler->getLastRequest();
            $this->assertSame('PUT', $request->getMethod());
            $this->assertSame('https://storage.example.test/test-uploads/'.$object, (string) $request->getUri()->withQuery(''));
            $this->assertNotSame('public-read', $request->getHeaderLine('x-amz-acl'));
        }
    }
}
