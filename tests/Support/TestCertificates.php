<?php

namespace Tests\Support;

/**
 * Throwaway certificate chain for signing tests: a self-signed CA playing Apple's WWDR intermediate,
 * and a leaf "Pass Type ID" certificate signed by it. Never valid in Wallet; only proves the signing code.
 */
final class TestCertificates
{
    private static ?array $cached = null;

    /** @return array{cert: string, key: string, wwdr: string, password: string, dir: string} */
    public static function make(): array
    {
        if (self::$cached && is_file(self::$cached['cert'])) {
            return self::$cached;
        }

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'loyalty-test-certs-'.bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $cnf = $dir.DIRECTORY_SEPARATOR.'openssl.cnf';
        file_put_contents($cnf, <<<'CNF'
            [ req ]
            distinguished_name = req_dn
            [ req_dn ]
            [ v3_ca ]
            basicConstraints = critical,CA:true
            keyUsage = critical,keyCertSign,cRLSign
            subjectKeyIdentifier = hash
            [ v3_leaf ]
            basicConstraints = critical,CA:false
            keyUsage = critical,digitalSignature
            subjectKeyIdentifier = hash
            authorityKeyIdentifier = keyid
            CNF);

        $opts = fn (string $ext) => ['config' => $cnf, 'digest_alg' => 'sha256', 'x509_extensions' => $ext, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];

        $caKey = openssl_pkey_new($opts('v3_ca'));
        $caCsr = openssl_csr_new(['commonName' => 'Test WWDR CA', 'organizationName' => 'Loyalty Tests'], $caKey, $opts('v3_ca'));
        $caCert = openssl_csr_sign($caCsr, null, $caKey, 30, $opts('v3_ca'), 1);

        $leafKey = openssl_pkey_new($opts('v3_leaf'));
        $leafCsr = openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.loyalty', 'userId' => 'pass.test.loyalty'], $leafKey, $opts('v3_leaf'));
        $leafCert = openssl_csr_sign($leafCsr, $caCert, $caKey, 30, $opts('v3_leaf'), 2);

        $password = 'test-pass-'.bin2hex(random_bytes(3));
        $paths = [
            'cert' => $dir.DIRECTORY_SEPARATOR.'pass.pem',
            'key' => $dir.DIRECTORY_SEPARATOR.'pass.key',
            'wwdr' => $dir.DIRECTORY_SEPARATOR.'wwdr.pem',
        ];
        openssl_x509_export_to_file($leafCert, $paths['cert']);
        openssl_pkey_export_to_file($leafKey, $paths['key'], $password, ['config' => $cnf]);
        openssl_x509_export_to_file($caCert, $paths['wwdr']);

        return self::$cached = $paths + ['password' => $password, 'dir' => $dir];
    }

    /**
     * A fake Google service-account JSON signed with a throwaway RSA key, and config pointing at it.
     *
     * @return array{path: string, public_key: string, client_email: string, issuer_id: string}
     */
    public static function configureGoogle(): array
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'loyalty-test-google-'.bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $cnf = $dir.DIRECTORY_SEPARATOR.'openssl.cnf';
        file_put_contents($cnf, "[ req ]\ndistinguished_name = req_dn\n[ req_dn ]\n");

        $key = openssl_pkey_new(['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem, null, ['config' => $cnf]);
        $publicPem = openssl_pkey_get_details($key)['key'];

        $account = [
            'type' => 'service_account',
            'project_id' => 'loyalty-test',
            'private_key_id' => 'test-key-id',
            'private_key' => $privatePem,
            'client_email' => 'wallet@loyalty-test.iam.gserviceaccount.com',
            'client_id' => '1234567890',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ];
        $path = $dir.DIRECTORY_SEPARATOR.'service-account.json';
        file_put_contents($path, json_encode($account));

        config([
            'wallet.google.issuer_id' => '3388000000012345678',
            'wallet.google.service_account_path' => $path,
            'wallet.google.origins' => ['https://loyalty.test'],
        ]);

        return ['path' => $path, 'public_key' => $publicPem, 'client_email' => $account['client_email'], 'issuer_id' => '3388000000012345678'];
    }

    /** Points config('wallet.apple') at the test chain. */
    public static function configureApple(): array
    {
        $certs = self::make();
        config([
            'wallet.apple.pass_type_identifier' => 'pass.test.loyalty',
            'wallet.apple.team_identifier' => 'TESTTEAM01',
            'wallet.apple.certificate_path' => $certs['cert'],
            'wallet.apple.key_path' => $certs['key'],
            'wallet.apple.key_password' => $certs['password'],
            'wallet.apple.wwdr_path' => $certs['wwdr'],
        ]);

        return $certs;
    }
}
