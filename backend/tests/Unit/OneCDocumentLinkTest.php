<?php

namespace Tests\Unit;

use App\Models\Integration;
use App\Services\OneCDocumentLink;
use PHPUnit\Framework\TestCase;

class OneCDocumentLinkTest extends TestCase
{
    private const SALE = '7c3ffc88-16c9-11f1-a49b-aa6d27756d10';

    public function test_builds_a_web_client_link_from_the_odata_address(): void
    {
        $link = (new OneCDocumentLink)->document(
            $this->integration('http://46.17.250.225/InfoBase1/odata/standard.odata/'),
            'Document_РасходнаяНакладная',
            self::SALE,
        );

        $this->assertSame(
            'http://46.17.250.225/InfoBase1/#e1cib/data/Document.РасходнаяНакладная?ref=a49baa6d27756d1011f116c97c3ffc88',
            $link,
        );
    }

    public function test_reference_is_case_insensitive(): void
    {
        $link = (new OneCDocumentLink)->document(
            $this->integration('https://host.test/base/odata/standard.odata'),
            'Document_РеализацияТоваровУслуг',
            strtoupper(self::SALE),
        );

        $this->assertSame('https://host.test/base/#e1cib/data/Document.РеализацияТоваровУслуг?ref=a49baa6d27756d1011f116c97c3ffc88', $link);
    }

    public function test_no_link_when_the_publication_cannot_be_derived(): void
    {
        $links = new OneCDocumentLink;

        $this->assertNull($links->document($this->integration('https://host.test/custom-odata'), 'Document_РасходнаяНакладная', self::SALE));
        $this->assertNull($links->document($this->integration('https://host.test/base/odata/standard.odata'), 'Catalog_Контрагенты', self::SALE));
        $this->assertNull($links->document($this->integration('https://host.test/base/odata/standard.odata'), 'Document_РасходнаяНакладная', 'not-a-guid'));
    }

    public function test_counterparty_links_require_a_valid_reference_and_public_web_address(): void
    {
        $links = new OneCDocumentLink;

        $this->assertNull($links->counterparty($this->integration('https://user:secret@host.test/base/odata/standard.odata'), self::SALE));
        $this->assertNull($links->counterparty($this->integration('https://host.test/base/odata/standard.odata'), '00000000-0000-0000-0000-000000000000'));
    }

    private function integration(string $url): Integration
    {
        return new Integration(['odata_url' => $url]);
    }
}
