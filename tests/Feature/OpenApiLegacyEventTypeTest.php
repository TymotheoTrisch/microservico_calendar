<?php

namespace Tests\Feature;

use Tests\TestCase;

class OpenApiLegacyEventTypeTest extends TestCase
{
    public function test_openapi_does_not_document_legacy_type_contract(): void
    {
        $openApi = file_get_contents(base_path('docs/api/openapi.yaml'));

        $this->assertIsString($openApi);
        $this->assertStringNotContainsString('event'.'_type', $openApi);
        $this->assertStringNotContainsString('personal'.'_event', $openApi);
        $this->assertStringNotContainsString('holi'.'day', $openApi);
        $this->assertStringNotContainsString('black'.'out'.'_period', $openApi);
    }
}
