<?php

namespace Tests\Nucleo;

use PHPUnit\Framework\TestCase;

class FuncionesTest extends TestCase
{
    public function test_e_escapa_comillas_y_etiquetas(): void
    {
        $this->assertSame('&lt;b&gt;&quot;x&quot;&lt;/b&gt;', e('<b>"x"</b>'));
    }

    public function test_e_acepta_null(): void
    {
        $this->assertSame('', e(null));
    }
}
