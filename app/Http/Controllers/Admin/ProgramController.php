<?php

namespace App\Http\Controllers\Admin;

use App\Events\CardDesignChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProgramRequest;
use App\Http\Requests\Admin\UpdateProgramRequest;
use App\Models\Business;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Services\Audit\AuditLogger;
use App\Services\Wallet\CardDesign;
use App\Support\Branding\ThemePresets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProgramController extends Controller
{
    private const TRANSLATABLE = ['name', 'description', 'reward_title', 'reward_description', 'terms'];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LoyaltyProgram::class);

        $programs = LoyaltyProgram::query()
            ->withCount(['cards', 'cards as active_cards_count' => fn ($q) => $q->where('status', 'active')])
            ->orderByDesc('is_active')
            ->latest('id')
            ->get()
            ->map(fn (LoyaltyProgram $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'reward_title' => $p->reward_title,
                'stamps_required' => $p->stamps_required,
                'status' => $this->status($p),
                'cards_count' => $p->cards_count,
                'ends_at' => $p->ends_at?->toDateString(),
                'design' => $this->designFor($request->user()->business(), $p),
            ]);

        return Inertia::render('Programs/Index', ['programs' => $programs]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', LoyaltyProgram::class);

        return $this->form($request->user()->business(), null);
    }

    public function store(StoreProgramRequest $request): RedirectResponse
    {
        $program = LoyaltyProgram::create($request->programData());
        $this->audit->log('program.created', $program, ['name' => $program->getTranslations('name'), 'stamps_required' => $program->stamps_required]);

        return redirect()->route('programs.edit', $program)->with('success', __('Program created. Add the services that earn stamps, if any.'));
    }

    public function edit(Request $request, LoyaltyProgram $program): Response
    {
        $this->authorize('update', $program);

        return $this->form($request->user()->business(), $program);
    }

    public function update(UpdateProgramRequest $request, LoyaltyProgram $program): RedirectResponse
    {
        $program->fill($request->programData());
        $changes = $program->getDirty();
        $program->save();

        if ($changes) {
            $this->audit->log('program.updated', $program, $changes);
            CardDesignChanged::dispatch($program->business_id, $program->id);
        }

        $response = back()->with('success', __('Program saved.'));

        // Spec §5: lowering the target never takes stamps away; those cards earn on their next stamp.
        $over = LoyaltyCard::query()->where('program_id', $program->id)->where('stamps_count', '>=', $program->stamps_required)->count();
        if (array_key_exists('stamps_required', $changes) && $over > 0) {
            $response->with('warning', trans_choice(
                ':count card already has enough stamps for the new target. It gets its reward on the next stamp.|:count cards already have enough stamps for the new target. They get their reward on the next stamp.',
                $over,
            ));
        }

        return $response;
    }

    public function destroy(LoyaltyProgram $program): RedirectResponse
    {
        $this->authorize('delete', $program);

        $program->delete();
        $this->audit->log('program.deleted', $program);
        // Passes of this program become voided (Apple) / expired (Google).
        CardDesignChanged::dispatch($program->business_id, $program->id);

        return redirect()->route('programs.index')->with('success', __('Program archived. Existing cards were closed.'));
    }

    private function form(Business $business, ?LoyaltyProgram $program): Response
    {
        return Inertia::render('Programs/Form', [
            'program' => $program ? [
                'id' => $program->id,
                ...collect(self::TRANSLATABLE)->mapWithKeys(fn ($f) => [$f => [
                    'en' => $program->getTranslation($f, 'en', false) ?: null,
                    'ar' => $program->getTranslation($f, 'ar', false) ?: null,
                ]])->all(),
                ...$program->only(['stamps_required', 'stamp_cooldown_minutes', 'max_stamps_per_day', 'reward_validity_days', 'is_active', 'background_color', 'foreground_color', 'label_color', 'stamp_icon']),
                'starts_at' => $program->starts_at?->format('Y-m-d\TH:i'),
                'ends_at' => $program->ends_at?->format('Y-m-d\TH:i'),
                'status' => $this->status($program),
                'cards_count' => $program->cards()->count(),
            ] : null,
            'items' => $program
                ? $program->items()->orderBy('id')->get()->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => ['en' => $item->getTranslation('name', 'en', false) ?: null, 'ar' => $item->getTranslation('name', 'ar', false) ?: null],
                    'is_active' => $item->is_active,
                ])
                : [],
            'brand' => [
                'name' => $business->name,
                'logo_url' => $business->logoUrl(),
                'background_color' => $business->background_color,
                'foreground_color' => $business->foreground_color,
                'label_color' => $business->label_color,
                'stamp_icon' => $business->stamp_icon,
            ],
            'presets' => ThemePresets::all(),
            'icons' => CardDesign::ICONS,
        ]);
    }

    private function designFor(Business $business, LoyaltyProgram $program): array
    {
        return [
            'background' => $program->background_color ?: $business->background_color,
            'foreground' => $program->foreground_color ?: $business->foreground_color,
        ];
    }

    private function status(LoyaltyProgram $program): string
    {
        return match (true) {
            $program->hasEnded() => 'ended',
            ! $program->is_active => 'paused',
            $program->starts_at?->isFuture() ?? false => 'scheduled',
            default => 'active',
        };
    }
}
