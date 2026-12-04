<?php

namespace App\Services\Wallet;

use App\Models\Business;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Support\Branding\Contrast;
use Illuminate\Support\Facades\Storage;

/**
 * Everything the visual layer (strip image, Apple pass, Google object, web card) needs to draw a card.
 * Program colours override business colours; the foreground is contrast-guarded against the background.
 */
final class CardDesign
{
    public const ICONS = ['check', 'star', 'heart', 'scissors', 'coffee', 'cup', 'burger', 'paw', 'sparkle', 'leaf', 'dumbbell', 'crown', 'gift'];

    public function __construct(
        public readonly string $background,
        public readonly string $foreground,
        public readonly string $label,
        public readonly string $icon,
        public readonly ?string $customIconPath,
        public readonly int $stampsRequired,
        public readonly int $stampsCount,
        public readonly bool $rewardReady,
    ) {}

    public static function fromCard(LoyaltyCard $card): self
    {
        return self::build($card->business, $card->program, $card->stamps_count, $card->rewards_available > 0);
    }

    /** What the card looks like with $stamps stamps; used by the program editor's live preview. */
    public static function preview(LoyaltyProgram $program, int $stamps): self
    {
        $stamps = max(0, min($stamps, $program->stamps_required));

        return self::build($program->business, $program, $stamps, $stamps >= $program->stamps_required);
    }

    /**
     * The editor's live preview: saved program/business values overridden by whatever the form shows.
     *
     * @param  array{stamps?: int, stamps_required?: int, background?: string, foreground?: string, label?: string, icon?: string, ready?: bool}  $overrides
     */
    public static function editorPreview(Business $business, ?LoyaltyProgram $program, array $overrides): self
    {
        $base = $program
            ? self::preview($program, 0)
            : self::build($business, new LoyaltyProgram(['stamps_required' => 8]), 0, false);

        $required = (int) ($overrides['stamps_required'] ?? $base->stampsRequired);
        $stamps = max(0, min((int) ($overrides['stamps'] ?? 0), $required));
        $background = Contrast::normalize($overrides['background'] ?? $base->background);
        $icon = $overrides['icon'] ?? $base->icon;

        return new self(
            background: $background,
            foreground: Contrast::nearestCompliant($overrides['foreground'] ?? $base->foreground, $background, 3.0),
            label: Contrast::nearestCompliant($overrides['label'] ?? $base->label, $background, 3.0),
            icon: in_array($icon, self::ICONS, true) ? $icon : 'check',
            customIconPath: $base->customIconPath,
            stampsRequired: max(1, $required),
            stampsCount: $stamps,
            rewardReady: (bool) ($overrides['ready'] ?? $stamps >= $required),
        );
    }

    private static function build(Business $business, LoyaltyProgram $program, int $count, bool $ready): self
    {
        $background = Contrast::normalize($program->background_color ?: $business->background_color ?: '#111827');
        $foreground = Contrast::nearestCompliant($program->foreground_color ?: $business->foreground_color ?: '#FFFFFF', $background, 3.0);
        $label = Contrast::nearestCompliant($program->label_color ?: $business->label_color ?: $foreground, $background, 3.0);
        $icon = $program->stamp_icon ?: $business->stamp_icon ?: 'check';

        $customIconPath = null;
        if ($business->stamp_icon_path && Storage::disk('public')->exists($business->stamp_icon_path)) {
            $customIconPath = Storage::disk('public')->path($business->stamp_icon_path);
        }

        return new self(
            background: $background,
            foreground: $foreground,
            label: $label,
            icon: in_array($icon, self::ICONS, true) ? $icon : 'check',
            customIconPath: $customIconPath,
            stampsRequired: max(1, (int) $program->stamps_required),
            stampsCount: max(0, $count),
            rewardReady: $ready,
        );
    }

    /** Stable hash of everything that changes the picture: seeds the noise and names cache entries. */
    public function hash(): string
    {
        return md5(json_encode(get_object_vars($this)));
    }
}
