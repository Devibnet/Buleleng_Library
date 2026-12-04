<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AdminActivityLogger;
use App\Services\SiteSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
            ['institution', 'contact', 'announcement', 'policy', 'content'],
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
}
