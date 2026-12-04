<?php

namespace Tests\Unit\Wallet;

use App\Services\Wallet\Apple\PassSigner;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestCertificates;
use ZipArchive;

class PassSignerTest extends TestCase
{
    public function test_package_contains_manifest_and_valid_signature(): void
    {
        $certs = TestCertificates::make();
        $signer = new PassSigner($certs['cert'], $certs['key'], $certs['password'], $certs['wwdr']);

        $files = [
            'pass.json' => '{"formatVersion":1,"logoText":"صالون"}',
            'icon.png' => random_bytes(64),
            'ar.lproj/pass.strings' => "\xFF\xFE".mb_convert_encoding('"A" = "ب";', 'UTF-16LE', 'UTF-8'),
        ];
        $bytes = $signer->package($files);

        $zipPath = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($zipPath, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $manifestJson = $zip->getFromName('manifest.json');
        $manifest = json_decode($manifestJson, true);
        $this->assertSame(array_keys($files), array_keys($manifest));
        foreach ($files as $name => $content) {
            $this->assertSame(sha1($content), $manifest[$name], $name);
            $this->assertSame($content, $zip->getFromName($name));
        }

        $signature = $zip->getFromName('signature');
        $zip->close();
        $this->assertNotFalse($signature);
        $this->assertSame("\x30", $signature[0], 'signature is DER (ASN.1 SEQUENCE)');

        $manifestPath = tempnam(sys_get_temp_dir(), 'mf');
        $sigPath = tempnam(sys_get_temp_dir(), 'sg');
        file_put_contents($manifestPath, $manifestJson);
        file_put_contents($sigPath, $signature);

        // Full chain verification against the test CA — no NOVERIFY.
        // Detached CMS: the signed content is input_filename, the signature is sigfile.
        while (openssl_error_string()) {
        }
        $this->assertTrue(openssl_cms_verify(
            $manifestPath,
            OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED,
            null,
            [$certs['wwdr']],
            null,
            null,
            null,
            $sigPath,
            OPENSSL_ENCODING_DER,
        ), (string) openssl_error_string());

        // A tampered manifest must not verify.
        file_put_contents($manifestPath, $manifestJson.' ');
        $this->assertFalse(openssl_cms_verify($manifestPath, OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, null, [$certs['wwdr']], null, null, null, $sigPath, OPENSSL_ENCODING_DER));
    }

    public function test_wrong_key_password_throws(): void
    {
        $certs = TestCertificates::make();
        $this->expectException(\RuntimeException::class);
        (new PassSigner($certs['cert'], $certs['key'], 'wrong', $certs['wwdr']))->package(['pass.json' => '{}']);
    }
}
