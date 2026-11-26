<?php
namespace App\Services\WhatsApp;

class PhoneNormalizer
{
    public static function validateSplit($area, $numero)
    {
        $cleanArea = preg_replace('/\D/', '', (string)$area);
        $cleanNum = preg_replace('/\D/', '', (string)$numero);

        if ($cleanArea === '' || $cleanNum === '') {
            return self::fail('Debe ingresar el código de área y el número.');
        }
        if (substr($cleanArea, 0, 1) === '0') {
            return self::fail('El código de área no debe empezar con 0.');
        }
        if (strlen($cleanArea) < 2 || strlen($cleanArea) > 4) {
            return self::fail('El código de área debe tener entre 2 y 4 dígitos.');
        }
        if (substr($cleanNum, 0, 2) === '15') {
            return self::fail('El número no debe incluir el 15.');
        }
        if (strlen($cleanNum) < 6 || strlen($cleanNum) > 8) {
            return self::fail('El número debe tener entre 6 y 8 dígitos.');
        }
        if ((strlen($cleanArea) + strlen($cleanNum)) !== 10) {
            return self::fail('La suma de dígitos de código de área y número debe ser exactamente 10.');
        }

        $e164 = '549' . $cleanArea . $cleanNum;
        if (!preg_match('/^549\d{10}$/', $e164)) {
            return self::fail('El teléfono resultante no es válido para WhatsApp.');
        }

        return array(
            'valido'      => true,
            'e164'        => $e164,
            'legible'     => self::formatReadable($cleanArea, $cleanNum),
            'codigo_area' => $cleanArea,
            'numero'      => $cleanNum,
            'error'       => null,
        );
    }

    public static function normalize($phone)
    {
        if ($phone === null || trim((string)$phone) === '') {
            return self::fail('El teléfono no puede estar vacío.');
        }

        $digits = preg_replace('/\D/', '', (string)$phone);
        if ($digits === '') {
            return self::fail('El teléfono no contiene dígitos.');
        }

        if (substr($digits, 0, 2) === '00') {
            $digits = substr($digits, 2);
        }
        if (substr($digits, 0, 2) === '54') {
            $digits = substr($digits, 2);
            if (substr($digits, 0, 1) === '9') {
                $digits = substr($digits, 1);
            }
        }
        if (substr($digits, 0, 1) === '0') {
            $digits = substr($digits, 1);
        }

        $detectedArea = null;
        $detectedNum = null;

        if (strlen($digits) === 12) {
            $found15 = false;
            foreach (array(2, 3, 4) as $areaLen) {
                if (substr($digits, $areaLen, 2) === '15') {
                    $area = substr($digits, 0, $areaLen);
                    $num = substr($digits, $areaLen + 2);
                    $digits = $area . $num;
                    $detectedArea = $area;
                    $detectedNum = $num;
                    $found15 = true;
                    break;
                }
            }
            if (!$found15) {
                return self::fail('Número inválido: 12 dígitos sin formato celular argentino con 15.');
            }
        }

        if (strlen($digits) !== 10) {
            return self::fail('El teléfono debe contener 10 dígitos (código de área + número local).');
        }

        if ($detectedArea === null) {
            $split = self::split10Digits($digits);
            $detectedArea = $split['area'];
            $detectedNum = $split['numero'];
        }

        $e164 = '549' . $digits;
        if (!preg_match('/^549\d{10}$/', $e164)) {
            return self::fail('Formato final no coincide con ^549\d{10}$.');
        }

        return array(
            'valido'      => true,
            'e164'        => $e164,
            'legible'     => self::formatReadable($detectedArea, $detectedNum),
            'codigo_area' => $detectedArea,
            'numero'      => $detectedNum,
            'error'       => null,
        );
    }

    public static function split10Digits($digits)
    {
        if (strlen($digits) !== 10) {
            return array('area' => substr($digits, 0, 3), 'numero' => substr($digits, 3));
        }
        if (substr($digits, 0, 2) === '11') {
            return array('area' => '11', 'numero' => substr($digits, 2));
        }
        $fourDigitPrefixes = array('3888', '3886', '3887', '3885', '3878', '3876', '3873');
        $p4 = substr($digits, 0, 4);
        if (in_array($p4, $fourDigitPrefixes, true)) {
            return array('area' => $p4, 'numero' => substr($digits, 4));
        }
        return array('area' => substr($digits, 0, 3), 'numero' => substr($digits, 3));
    }

    public static function formatReadable($area, $numero)
    {
        $numStr = (string)$numero;
        $len = strlen($numStr);
        if ($len === 7 || $len === 6) {
            $formatted = substr($numStr, 0, 3) . '-' . substr($numStr, 3);
        } elseif ($len === 8) {
            $formatted = substr($numStr, 0, 4) . '-' . substr($numStr, 4);
        } else {
            $formatted = $numStr;
        }
        return '+54 9 ' . $area . ' ' . $formatted;
    }

    public static function formatE164($e164)
    {
        if (!$e164 || strlen($e164) !== 13 || substr($e164, 0, 3) !== '549') {
            return $e164;
        }
        $split = self::split10Digits(substr($e164, 3));
        return self::formatReadable($split['area'], $split['numero']);
    }

    private static function fail($error)
    {
        return array(
            'valido'      => false,
            'e164'        => null,
            'legible'     => null,
            'codigo_area' => null,
            'numero'      => null,
            'error'       => $error,
        );
    }
}
