<?php

namespace Tests\Unit;

use App\Support\Security\Totp;
use Tests\TestCase;

class TotpTest extends TestCase
{
    /** Chiave di prova dell'RFC 6238: "12345678901234567890". */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_il_codice_coincide_con_il_vettore_dell_rfc(): void
    {
        $this->assertSame('287082', Totp::code(self::SECRET, 59));
        $this->assertSame('081804', Totp::code(self::SECRET, 1111111109));
    }

    public function test_base32_va_e_torna(): void
    {
        $bytes = random_bytes(20);

        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $this->assertSame(self::SECRET, Totp::base32Encode('12345678901234567890'));
    }

    public function test_si_accetta_il_passo_precedente_e_non_uno_lontano(): void
    {
        $now = 1_700_000_000;

        $this->assertTrue(Totp::verify(self::SECRET, Totp::code(self::SECRET, $now - 30), $now));
        $this->assertFalse(Totp::verify(self::SECRET, Totp::code(self::SECRET, $now - 300), $now));
    }

    public function test_un_codice_non_si_riusa(): void
    {
        $now = 1_700_000_100;
        $code = Totp::code(self::SECRET, $now);

        $this->assertTrue(Totp::verify(self::SECRET, $code, $now));
        $this->assertFalse(Totp::verify(self::SECRET, $code, $now));
    }

    public function test_input_malformati_sono_respinti(): void
    {
        foreach (['', 'abcdef', '12345', '1234567', '12 34'] as $input) {
            $this->assertFalse(Totp::verify(self::SECRET, $input, 1_700_000_200));
        }
    }
}
