<?php

namespace Tests\Feature;

use Tests\TestCase;

class SuperAdminSwaggerDocumentationTest extends TestCase
{
    public function test_superadmin_swagger_ui_and_docs_json_are_accessible(): void
    {
        $this->artisan('l5-swagger:generate', ['documentation' => 'superadmin'])
            ->assertSuccessful();

        $uiResponse = $this->get('/api/documentation/superadmin');
        $uiResponse->assertStatus(200);
        $uiResponse->assertSee('docs/superadmin', false);

        $jsonResponse = $this->get('/docs/superadmin');
        $jsonResponse->assertStatus(200);

        $spec = $jsonResponse->json();
        $this->assertIsArray($spec);
        $this->assertEquals('ATLAS API - Dokumentasi Khusus Super Admin', $spec['info']['title'] ?? null);

        // Pastikan endpoint auth + eksklusif super_admin + operasional utama terdokumentasi
        $this->assertArrayHasKey('/api/v1/auth/admin/login', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/access/users/{id}/impersonate', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/access/users/{id}/reset-link', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/access/users/{id}/toggle-status', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/site-settings', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/quarantine', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/circulation/borrow', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/api/v1/admin/lockers/desk/borrow', $spec['paths'] ?? []);
    }
}
