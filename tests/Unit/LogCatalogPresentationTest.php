<?php

namespace Tests\Unit;

use App\Support\LogCatalogPresentation;
use Tests\TestCase;

class LogCatalogPresentationTest extends TestCase
{
    public function test_it_decodes_catalog_entities_and_resolves_a_service_logo(): void
    {
        $presentation = LogCatalogPresentation::presentation(
            'YouTube&#8482; Views &amp; Subscribers',
            'Aged accounts &amp; ready for growth',
            'Global',
            '?'
        );

        $this->assertSame('YouTube™ Views & Subscribers', $presentation['name']);
        $this->assertSame('Aged accounts & ready for growth', $presentation['description']);
        $this->assertSame('YouTube', $presentation['service_name']);
        $this->assertSame('https://cdn.simpleicons.org/youtube', $presentation['service_logo_url']);
    }

    public function test_it_resolves_country_from_country_names_and_service_listing_text(): void
    {
        $fromName = LogCatalogPresentation::presentation('TikTok accounts', null, 'United Kingdom', null);
        $fromAlias = LogCatalogPresentation::presentation('WhatsApp account', null, 'UK', null);
        $fromText = LogCatalogPresentation::presentation('Facebook accounts - USA & MIX IP', null, 'Global', '?');

        $this->assertSame(['United Kingdom', 'GB'], [$fromName['country'], $fromName['country_code']]);
        $this->assertSame(['United Kingdom', 'GB'], [$fromAlias['country'], $fromAlias['country_code']]);
        $this->assertSame(['United States', 'US'], [$fromText['country'], $fromText['country_code']]);
    }

    public function test_country_inference_does_not_match_short_words_in_product_descriptions(): void
    {
        $presentation = LogCatalogPresentation::presentation(
            'Social profile package',
            'Sign in today and get started',
            'Global',
            null
        );

        $this->assertSame('Global / Mixed', $presentation['country']);
        $this->assertNull($presentation['country_code']);
    }

    public function test_it_has_a_branded_fallback_for_services_without_known_logos(): void
    {
        $presentation = LogCatalogPresentation::presentation('Custom marketplace access', null, null, null);

        $this->assertSame('Custom marketplace', $presentation['service_name']);
        $this->assertSame('C', $presentation['service_initial']);
        $this->assertNull($presentation['service_logo_url']);
    }

    public function test_it_uses_the_catalog_category_when_the_product_title_is_generic(): void
    {
        $presentation = LogCatalogPresentation::presentation(
            'Profile activity package',
            null,
            null,
            null,
            null,
            'TikTok'
        );

        $this->assertSame('TikTok', $presentation['service_name']);
        $this->assertSame('https://cdn.simpleicons.org/tiktok', $presentation['service_logo_url']);
    }
}
