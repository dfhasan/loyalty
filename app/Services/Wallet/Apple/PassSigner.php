<?php

namespace App\Services\Wallet\Apple;

use RuntimeException;
use ZipArchive;

/**
 * Packages pass files into a signed .pkpass: manifest.json (SHA-1 per file) plus a detached
 * CMS/PKCS#7 signature of the manifest, DER-encoded, made with the Pass Type ID certificate and
 * carrying the WWDR intermediate.
 */
final class PassSigner
{
    public function __construct(
        private string $certPath,
        private string $keyPath,
        private string $keyPassword,
        private string $wwdrPath,
    ) {}

    /** @param array<string,string> $files relative path => bytes */
    public function package(array $files): string
    {
        $manifest = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pkpass-'.bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);

        try {
            $manifestPath = $dir.DIRECTORY_SEPARATOR.'manifest.json';
            $signaturePath = $dir.DIRECTORY_SEPARATOR.'signature';
            file_put_contents($manifestPath, $manifest);

            $this->sign($manifestPath, $signaturePath);

            $zipPath = $dir.DIRECTORY_SEPARATOR.'pass.pkpass';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the pass archive.');
            }
            foreach ($files as $name => $bytes) {
                $zip->addFromString($name, $bytes);
            }
            $zip->addFromString('manifest.json', $manifest);
            $zip->addFromString('signature', (string) file_get_contents($signaturePath));
            $zip->close();

            return (string) file_get_contents($zipPath);
        } finally {
            array_map('unlink', glob($dir.DIRECTORY_SEPARATOR.'*') ?: []);
            @rmdir($dir);
        }
    }

    private function sign(string $manifestPath, string $signaturePath): void
    {
        $key = openssl_pkey_get_private('file://'.$this->keyPath, $this->keyPassword);
        if ($key === false) {
            throw new RuntimeException('Apple pass key could not be read: check APPLE_PASS_KEY and APPLE_PASS_KEY_PASSWORD. '.$this->opensslErrors());
        }
        $cert = openssl_x509_read('file://'.$this->certPath);
        if ($cert === false) {
            throw new RuntimeException('Apple pass certificate could not be read: check APPLE_PASS_CERT. '.$this->opensslErrors());
        }

        // CMS with DER output gives the detached signature Wallet expects without S/MIME unwrapping.
        $ok = openssl_cms_sign(
            $manifestPath,
            $signaturePath,
            $cert,
            $key,
            [],
            OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED,
            OPENSSL_ENCODING_DER,
            $this->wwdrPath,
        );

        if (! $ok) {
            throw new RuntimeException('Signing the pass manifest failed. '.$this->opensslErrors());
        }
    }

    private function opensslErrors(): string
    {
        $errors = [];
        while ($e = openssl_error_string()) {
            $errors[] = $e;
        }

        return implode('; ', $errors);
    }
}
