<?php
namespace App\Core;

use Exception;

/**
 * Cifrado AES-256-GCM compartido para secretos de WhatsApp y ARCA.
 * Mantiene compatibilidad exacta de formato con WhatsAppCrypto y ArcaCrypto del SIMA legado.
 */
class Crypto
{
    const CIPHER = 'aes-256-gcm';

    /**
     * Obtiene la clave binaria de 32 bytes para un dominio ('whatsapp' o 'arca').
     */
    public static function getKey($domain)
    {
        $upper = strtoupper($domain);
        $envKey = Env::get($upper . '_ENCRYPTION_KEY');
        if (!empty($envKey)) {
            return hash('sha256', $envKey, true);
        }

        $configuredPath = Env::get($upper . '_KEY_FILE');
        $rootDir = dirname(dirname(__DIR__));
        $candidates = array();
        if (!empty($configuredPath)) {
            $candidates[] = $configuredPath;
        }
        $candidates[] = $rootDir . '/config/' . $domain . '_secret.key';
        $candidates[] = dirname($rootDir) . '/sima/config/' . $domain . '_secret.key';

        foreach ($candidates as $path) {
            if ($path && file_exists($path)) {
                $content = trim((string)file_get_contents($path));
                if ($content !== '') {
                    return hash('sha256', $content, true);
                }
            }
        }

        $configDir = $rootDir . '/config';
        if (!is_dir($configDir)) {
            @mkdir($configDir, 0750, true);
        }
        $newKeyFile = $configDir . '/' . $domain . '_secret.key';
        if (!file_exists($newKeyFile)) {
            if (!empty($configuredPath)) {
                // Si se configuró una ruta explícita y no existe, generar otra clave haría
                // ilegibles los secretos ya cifrados con la original.
                throw new Exception('No se encuentra el archivo de clave configurado en ' . $upper . '_KEY_FILE: ' . $configuredPath);
            }
            $random = bin2hex(random_bytes(32));
            if (@file_put_contents($newKeyFile, $random, LOCK_EX) === false) {
                throw new Exception('No se pudo persistir la clave de cifrado en ' . $newKeyFile . '. Verifique permisos de escritura en config/.');
            }
            @chmod($newKeyFile, 0600);
            return hash('sha256', $random, true);
        }

        return hash('sha256', trim((string)file_get_contents($newKeyFile)), true);
    }

    public static function encrypt($domain, $plaintext)
    {
        if ($plaintext === null || $plaintext === '') {
            return '';
        }

        $key = self::getKey($domain);
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        $iv = random_bytes($ivLen);
        $tag = '';

        $ciphertext = openssl_encrypt(
            (string)$plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            16
        );

        if ($ciphertext === false) {
            throw new Exception('Error al cifrar secreto con OpenSSL (' . $domain . ').');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt($domain, $encoded)
    {
        if ($encoded === null || $encoded === '') {
            return '';
        }

        $raw = base64_decode((string)$encoded, true);
        if ($raw === false || strlen($raw) <= 28) {
            return '';
        }

        $key = self::getKey($domain);
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return $plaintext !== false ? $plaintext : '';
    }

    public static function maskSecret($secret)
    {
        $str = (string)$secret;
        if ($str === '') {
            return '';
        }
        $len = strlen($str);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($str, 0, 4) . str_repeat('*', min(12, $len - 8)) . substr($str, -4);
    }
}
