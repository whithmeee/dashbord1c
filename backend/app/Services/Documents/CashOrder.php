<?php

namespace App\Services\Documents;

enum CashOrder: string
{
    case Receipt = 'cash_receipt';
    case Expense = 'cash_expense';

    public function accountingEntity(): string
    {
        return $this === self::Receipt ? 'Document_ПриходныйКассовыйОрдер' : 'Document_РасходныйКассовыйОрдер';
    }

    public function accountingOperation(): string
    {
        return $this === self::Receipt ? 'ОплатаПокупателя' : 'ОплатаПоставщику';
    }

    public function accountingEnum(): string
    {
        return $this === self::Receipt ? 'ВидыОперацийПКО' : 'ВидыОперацийРКО';
    }

    public function unfEntity(): string
    {
        return match ($this) {
            self::Receipt => 'Document_ПоступлениеВКассу',
            self::Expense => 'Document_РасходИзКассы',
        };
    }

    public function operation(): string
    {
        return match ($this) {
            self::Receipt => 'customer_payment',
            self::Expense => 'supplier_payment',
        };
    }

    public function unfEnum(): string
    {
        return match ($this) {
            self::Receipt => 'ВидыОперацийПоступлениеВКассу',
            self::Expense => 'ВидыОперацийРасходИзКассы',
        };
    }

    public function unfOperation(): string
    {
        return match ($this) {
            self::Receipt => 'ОтПокупателя',
            self::Expense => 'Поставщику',
        };
    }

    public function partyField(): string
    {
        return match ($this) {
            self::Receipt => 'ПринятоОт',
            self::Expense => 'Выдать',
        };
    }
}
