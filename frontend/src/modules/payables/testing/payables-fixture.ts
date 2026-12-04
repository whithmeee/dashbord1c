export const payablesReportResponse = {
  as_of: '2026-11-30',
  generated_at: '2026-12-02T10:00:00+00:00',
  configuration: 'unf',
  organization: null,
  organizations: [
    { id: 'org-1', name: 'ООО Первая' },
    { id: 'org-2', name: 'ООО Вторая' },
  ],
  notices: [{ code: 'terms_partial', message: 'Часть документов 1С не прочиталась. Сроки по ним не подтверждены и вошли в остаток без срока.' }],
  terms_available: true,
  summary: { suppliers: 2, debt: '350.00', advance: '50.00', due: '300.00', overdue: '100.00', today: '50.00', future: '30.00', unconfirmed: '120.00' },
  selection: { suppliers: 2, debt: '350.00', advance: '50.00', due: '300.00', overdue: '100.00', today: '50.00', future: '30.00', unconfirmed: '120.00' },
  total: 2,
  page: 1,
  page_size: 50,
  items: [
    { key: 'supplier-1', name: 'ООО Поставщик', open_url: 'https://onec.test/#e1cib/data/Catalog.Контрагенты?ref=1', debt: '200.00', advance: '0.00', due: '200.00', overdue: '100.00', today: '50.00', future: '30.00', unconfirmed: '20.00' },
    { key: 'supplier-2', name: 'ИП Иванов', open_url: null, debt: '150.00', advance: '50.00', due: '100.00', overdue: '0.00', today: '0.00', future: '0.00', unconfirmed: '100.00' },
  ],
}

export const payablesSupplierResponse = {
  supplier: { key: 'supplier-1', name: 'ООО Поставщик', open_url: 'https://onec.test/#e1cib/data/Catalog.Контрагенты?ref=1', debt: '200.00', advance: '0.00', due: '200.00', overdue: '100.00', today: '50.00', future: '30.00', unconfirmed: '20.00' },
  notices: [],
  contracts: [
    {
      contract: 'Договор поставки № 7',
      organization: 'ООО Первая',
      debt: '200.00',
      advance: '0.00',
      due: '200.00',
      advance_note: null,
      missing: null,
      documents: [
        { document: 'Приходная накладная № 000001 от 10.11.2026', open_url: 'https://onec.test/#e1cib/data/Document.ПриходнаяНакладная?ref=2', remaining: '120.00', document_amount: '200.00', paid: '80.00', due_date: '2026-11-20', status: 'overdue' },
      ],
    },
    {
      contract: null,
      organization: null,
      debt: '0.00',
      advance: '0.00',
      due: '0.00',
      advance_note: null,
      missing: 'В 1С остаток не привязан к организации или договору, поэтому документальную разбивку подтвердить нельзя.',
      documents: [],
    },
  ],
}
