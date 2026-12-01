<?php
namespace App\Nucleo;
class Dinero
{
    public static function usd(int $centavos):string {
        $signo=$centavos<0?'-':'';$absoluto=abs($centavos);
        return $signo.'USD '.intdiv($absoluto,100).'.'.str_pad((string)($absoluto%100),2,'0',STR_PAD_LEFT);
    }
}
