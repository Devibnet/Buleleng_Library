<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AdminActivityLogger;
use App\Services\SiteSettingService;
use App\Services\WebpImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SiteSettingController extends Controller
{
    public function __construct(
        protected SiteSettingService $siteSettingService,
        protected AdminActivityLogger $activityLogger,
    ) {
    }

    public function publicShow(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Pengaturan situs berhasil dimuat.',
            'data'    => $this->siteSettingService->getSettings(),
        ]);
    }

    public function adminShow(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Pengaturan website berhasil dimuat.',
            'data'    => $this->siteSettingService->getSettings(),
        ]);
    }

    public function adminUpdate(Request $request): JsonResponse
    {
        $updated = $this->siteSettingService->updateSettings($request->all());

        /** @var Admin|null $actor */
        $actor = $request->user();
        $sections = array_values(array_intersect(
            ['institution', 'contact', 'social', 'announcement', 'policy', 'content'],
            array_keys($request->all())
        ));
        $sectionLabel = ! empty($sections) ? implode(', ', $sections) : 'pengaturan website';

        $this->activityLogger->log(
            $request,
            $actor,
            'site_settings_updated',
            null,
            [],
            "Memperbarui informasi website ({$sectionLabel})",
            null,
            'Pengaturan Website'
        );

        return response()->json([
            'success' => true,
            'message' => 'Informasi website & layanan berhasil disimpan dan langsung diterapkan.',
            'data'    => $updated,
        ]);
    }

    /** POST /api/v1/admin/site-settings/logo (multipart, field "logo") */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'logo.required' => 'Pilih file logo terlebih dahulu.',
            'logo.mimes' => 'Logo harus berupa gambar PNG, JPG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
        ]);

        // Disimpan sebagai WebP; transparansi PNG tetap terjaga
        $path = WebpImageStorage::storeUploaded($request->file('logo'), 'site', 'logo', 'logo');
        $oldPath = $this->siteSettingService->setLogoPath($path);
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('public')->delete($oldPath);
        }

        $this->logLogoChange($request, 'Mengganti logo website');

        return response()->json([
            'success' => true,
            'message' => 'Logo website berhasil diganti.',
            'data' => $this->siteSettingService->getSettings(),
        ]);
    }

    /** DELETE /api/v1/admin/site-settings/logo — kembali ke logo bawaan ATLAS. */
    public function deleteLogo(Request $request): JsonResponse
    {
        $oldPath = $this->siteSettingService->setLogoPath(null);
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        $this->logLogoChange($request, 'Mengembalikan logo website ke logo bawaan');

        return response()->json([
            'success' => true,
            'message' => 'Logo dikembalikan ke logo bawaan.',
            'data' => $this->siteSettingService->getSettings(),
        ]);
    }

    private function logLogoChange(Request $request, string $description): void
    {
        /** @var Admin|null $actor */
        $actor = $request->user();
        $this->activityLogger->log($request, $actor, 'site_settings_updated', null, [], $description, null, 'Pengaturan Website');
    }
}
