<?php

namespace Tests\Feature;

use Tests\TestCase;

class OpenApiLegacyEventTypeTest extends TestCase
{
    public function test_openapi_does_not_document_legacy_event_type_contract(): void
    {
        $openApi = file_get_contents(base_path('docs/api/openapi.yaml'));

        $this->assertIsString($openApi);
        $this->assertStringNotContainsString('event_type', $openApi);
        $this->assertStringNotContainsString('personal_event', $openApi);
        $this->assertStringNotContainsString('holiday', $openApi);
        $this->assertStringNotContainsString('blackout_period', $openApi);
    }
}
