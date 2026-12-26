<?php

namespace App\Enums\Flow;

/** Starea financiara a vizitei. O vizita se inchide doar cu „Încasat” sau cu o exceptie motivata, niciodata fals ca incasata. */
enum FinancialStatus: string
{
    case Open = 'deschis';
    case ToCollect = 'de_incasat';
    case Paid = 'incasat';
    case Exception = 'exceptie';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Nu e încă de încasat',
            self::ToCollect => 'De încasat',
            self::Paid => 'Încasat',
            self::Exception => 'Închis cu excepție',
        };
    }

    /** Exceptiile admise de specificatie; fiecare cere un motiv scris. */
    public static function exceptions(): array
    {
        return [
            'abonament' => 'Servicii incluse în abonament',
            'fara_cost' => 'Vizită fără cost',
            'plata_amanata' => 'Plată amânată aprobată',
            'neprezentat' => 'Pacient neprezentat',
            'plecat' => 'Plecat înainte de finalizare',
        ];
    }
}
