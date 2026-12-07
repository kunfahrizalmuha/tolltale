<?php
// Solana primitives the app needs without an SDK: base58, program derived addresses and little-endian reads.

class Sol
{
    const ALPHA = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function b58decode($s)
    {
        $n = gmp_init(0);
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $p = strpos(self::ALPHA, $s[$i]);
            if ($p === false) {
                throw new UpstreamError('Not a base58 address.');
            }
            $n = gmp_add(gmp_mul($n, 58), $p);
        }
        $bytes = '';
        if (gmp_cmp($n, 0) > 0) {
            $hex = gmp_strval($n, 16);
            $bytes = hex2bin(strlen($hex) % 2 ? '0' . $hex : $hex);
        }
        return str_repeat("\0", strspn($s, '1')) . $bytes;
    }

    public static function b58encode($bin)
    {
        $lead = strlen($bin) - strlen(ltrim($bin, "\0"));
        $rest = ltrim($bin, "\0");
        $out = '';
        if ($rest !== '') {
            $n = gmp_init(bin2hex($rest), 16);
            while (gmp_cmp($n, 0) > 0) {
                list($n, $r) = gmp_div_qr($n, 58);
                $out = self::ALPHA[gmp_intval($r)] . $out;
            }
        }
        return str_repeat('1', $lead) . $out;
    }

    /**
     * Whether 32 bytes decode to a point on the ed25519 curve, the way Solana decides it (curve25519-dalek's
     * decompress): y is read mod p with the sign bit cleared, and the point exists when (y^2 - 1) / (d y^2 + 1)
     * is a square mod p.
     */
    public static function onCurve($b)
    {
        static $p = null, $d, $half;
        if ($p === null) {
            $p = gmp_sub(gmp_pow(2, 255), 19);
            $d = gmp_mod(gmp_mul(-121665, gmp_invert(121666, $p)), $p);
            $half = gmp_div_q(gmp_sub($p, 1), 2);
        }
        $b[31] = chr(ord($b[31]) & 0x7f);
        $y = gmp_mod(gmp_init(bin2hex(strrev($b)), 16), $p);
        $y2 = gmp_mod(gmp_mul($y, $y), $p);
        $u = gmp_mod(gmp_sub($y2, 1), $p);
        $v = gmp_mod(gmp_add(gmp_mul($d, $y2), 1), $p);
        $w = gmp_mod(gmp_mul($u, gmp_invert($v, $p)), $p);
        if (gmp_cmp($w, 0) === 0) {
            return true;
        }
        return gmp_cmp(gmp_powm($w, $half, $p), 1) === 0;
    }

    /** findProgramAddress: the first bump from 255 down whose hash is off the curve. Seeds are raw byte strings. */
    public static function pda($seeds, $program)
    {
        $prog = self::b58decode($program);
        for ($bump = 255; $bump >= 0; $bump--) {
            $h = hash('sha256', implode('', $seeds) . chr($bump) . $prog . 'ProgramDerivedAddress', true);
            if (!self::onCurve($h)) {
                return self::b58encode($h);
            }
        }
        throw new UpstreamError('No program address for these seeds.');
    }

    public static function ata($owner, $mint, $tokenProgram = Rpc::TOKEN)
    {
        return self::pda(array(self::b58decode($owner), self::b58decode($tokenProgram), self::b58decode($mint)), 'ATokenGPvbdGVxr1b2hvZbsiqW5xWH25efTNsLJA8knL');
    }

    /* Little-endian reads from account data. */
    public static function pk($d, $o)
    {
        return self::b58encode(substr($d, $o, 32));
    }
    public static function u8($d, $o)
    {
        return ord($d[$o]);
    }
    public static function u16($d, $o)
    {
        $v = unpack('v', substr($d, $o, 2));
        return $v[1];
    }
    public static function u32($d, $o)
    {
        $v = unpack('V', substr($d, $o, 4));
        return $v[1];
    }
    public static function i32($d, $o)
    {
        $v = self::u32($d, $o);
        return $v >= 0x80000000 ? $v - 0x100000000 : $v;
    }
    /** u64 and u128 as floats: amounts and liquidity are displayed, never used to sign. */
    public static function u64($d, $o)
    {
        return (float) gmp_strval(gmp_init(bin2hex(strrev(substr($d, $o, 8))), 16));
    }
    public static function u128($d, $o)
    {
        return (float) gmp_strval(gmp_init(bin2hex(strrev(substr($d, $o, 16))), 16));
    }
}
