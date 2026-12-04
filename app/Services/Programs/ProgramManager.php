<?php

namespace App\Services\Programs;

use App\Events\CardDesignChanged;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Services\Audit\AuditLogger;

/** Program and service (item) changes shared by the admin pages and the API; each is audited. */
class ProgramManager
{
    public function __construct(private AuditLogger $audit) {}

    public function create(array $data): LoyaltyProgram
    {
        $program = LoyaltyProgram::create($data);
        $this->audit->log('program.created', $program, ['name' => $program->getTranslations('name'), 'stamps_required' => $program->stamps_required]);

        return $program;
    }

    /**
     * @return int how many cards already hold enough stamps for a lowered target (0 when the target did not change)
     */
    public function update(LoyaltyProgram $program, array $data): int
    {
        $program->fill($data);
        $changes = $program->getDirty();
        $program->save();

        if (! $changes) {
            return 0;
        }

        $this->audit->log('program.updated', $program, $changes);
        CardDesignChanged::dispatch($program->business_id, $program->id);

        // Spec §5: lowering the target never takes stamps away; those cards earn on their next stamp.
        return array_key_exists('stamps_required', $changes)
            ? LoyaltyCard::query()->where('program_id', $program->id)->where('stamps_count', '>=', $program->stamps_required)->count()
            : 0;
    }

    /** Soft delete; passes of this program become voided (Apple) / expired (Google) on the next sync. */
    public function archive(LoyaltyProgram $program): void
    {
        $program->delete();
        $this->audit->log('program.deleted', $program);
        CardDesignChanged::dispatch($program->business_id, $program->id);
    }

    public function addItem(LoyaltyProgram $program, array $data): LoyaltyProgramItem
    {
        $item = $program->items()->create([...$data, 'business_id' => $program->business_id]);
        $this->audit->log('program_item.created', $item, ['program_id' => $program->id, 'name' => $item->getTranslations('name')]);

        return $item;
    }

    public function updateItem(LoyaltyProgramItem $item, array $data): void
    {
        $item->update($data);
        if ($item->getChanges()) {
            $this->audit->log('program_item.updated', $item, $item->getChanges());
        }
    }

    public function removeItem(LoyaltyProgramItem $item): void
    {
        $item->delete();
        $this->audit->log('program_item.deleted', $item, ['program_id' => $item->program_id]);
    }
}
