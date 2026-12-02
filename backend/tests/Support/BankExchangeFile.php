<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

final class BankExchangeFile
{
    public const ACCOUNT = '40702810000000000001';

    public const PARTY = '40702810000000000002';

    public static function upload(string $encoding = 'Windows-1251'): UploadedFile
    {
        $contents = str_replace(['ACCOUNT', 'COUNTERPARTY', 'ENCODING'], [
            self::ACCOUNT, self::PARTY, $encoding === 'CP866' ? 'DOS' : 'Windows',
        ], self::contents());

        return UploadedFile::fake()->createWithContent('kl_to_1c.txt', mb_convert_encoding($contents, $encoding, 'UTF-8'));
    }

    private static function contents(): string
    {
        return <<<'TEXT'
1CClientBankExchange
ВерсияФормата=1.03
Кодировка=ENCODING
ДатаНачала=30.11.2026
ДатаКонца=30.11.2026
РасчСчет=ACCOUNT
СекцияРасчСчет
ДатаНачала=30.11.2026
РасчСчет=ACCOUNT
НачальныйОстаток=1000.00
ВсегоПоступило=1250.25
ВсегоСписано=500.00
КонечныйОстаток=1750.25
КонецРасчСчет
СекцияДокумент=Платежное поручение
Номер=1
Дата=29.11.2026
Сумма=1250.25
ПлательщикСчет=COUNTERPARTY
ПлательщикИНН=7700000002
Плательщик1=Контрагент
ПолучательСчет=ACCOUNT
ДатаПоступило=30.11.2026
НазначениеПлатежа1=Оплата по договору
НазначениеПлатежа2=За услуги
КонецДокумента
СекцияДокумент=Платежное поручение
Номер=2
Дата=30.11.2026
Сумма=500.00
ПлательщикСчет=ACCOUNT
ПолучательСчет=COUNTERPARTY
ПолучательИНН=7700000002
ДатаСписано=30.11.2026
НазначениеПлатежа=Оплата поставщику
КонецДокумента
СекцияДокумент=Платежное поручение
Номер=3
Дата=30.11.2026
Сумма=50.00
ПлательщикСчет=ACCOUNT
ПолучательСчет=COUNTERPARTY
ПолучательИНН=7700000002
НазначениеПлатежа=Оплата поставщику
КонецДокумента
КонецФайла
TEXT;
    }
}
