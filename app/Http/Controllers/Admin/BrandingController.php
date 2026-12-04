<?php

namespace App\Http\Controllers\Admin;

use App\Events\CardDesignChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBrandingRequest;
use App\Models\Business;
use App\Models\LoyaltyProgram;
use App\Services\Audit\AuditLogger;
use App\Services\Branding\LogoProcessor;
use App\Services\Wallet\CardDesign;
use App\Support\Branding\ThemePresets;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class BrandingController extends Controller
{
    /** Fields that change what the pass looks like; editing only these re-syncs wallets. */
    private const DESIGN_FIELDS = ['name', 'background_color', 'foreground_color', 'label_color', 'stamp_icon', 'logo_path', 'icon_path', 'stamp_icon_path'];

    public function edit(Request $request): Response
    {
        $business = $request->user()->business();
        $this->authorize('update', $business);

        $program = LoyaltyProgram::query()->where('is_active', true)->latest('id')->first();

        return Inertia::render('Settings/Branding', [
            'business' => [
                ...$business->only(['id', 'name', 'theme_preset', 'background_color', 'foreground_color', 'label_color', 'stamp_icon', 'default_locale', 'timezone', 'contact_email', 'contact_phone']),
                'logo_url' => $business->logoUrl(),
                'icon_url' => $business->imageUrl('icon_path'),
                'stamp_icon_url' => $business->imageUrl('stamp_icon_path'),
            ],
            'sample' => [
                'reward_title' => $program?->reward_title ?: __('Free reward'),
                'stamps_required' => $program?->stamps_required ?? 8,
            ],
            'presets' => ThemePresets::all(),
            'icons' => CardDesign::ICONS,
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(UpdateBrandingRequest $request, LogoProcessor $images, AuditLogger $audit): RedirectResponse
    {
        /** @var Business $business */
        $business = $request->user()->business();
        $data = $request->safe()->except(['logo', 'icon', 'stamp_icon_file', 'remove_logo', 'remove_icon', 'remove_stamp_icon']);

        foreach (['logo' => 'logo_path', 'icon' => 'icon_path', 'stamp_icon_file' => 'stamp_icon_path'] as $input => $column) {
            $kind = $input === 'stamp_icon_file' ? 'stamp_icon' : $input;
            if ($request->hasFile($input)) {
                try {
                    $data[$column] = $images->store($request->file($input), $business, $kind);
                } catch (\InvalidArgumentException) {
                    return back()->withErrors([$input => __('This image could not be read. Use a PNG, JPG or WebP file.')]);
                }
            } elseif ($request->boolean('remove_'.$kind) && $business->{$column}) {
                Storage::disk('public')->delete($business->{$column});
                $data[$column] = null;
            }
        }

        $business->fill($data);
        $changes = $business->getDirty();
        $business->save();

        if ($changes) {
            $audit->log('branding.updated', $business, array_intersect_key($changes, array_flip([...self::DESIGN_FIELDS, 'default_locale', 'timezone', 'contact_email', 'contact_phone', 'theme_preset'])));
        }
        if (array_intersect(array_keys($changes), self::DESIGN_FIELDS)) {
            CardDesignChanged::dispatch($business->id);
        }

        return back()->with('success', __('Branding saved. Cards in wallets update within a minute.'));
    }
}
