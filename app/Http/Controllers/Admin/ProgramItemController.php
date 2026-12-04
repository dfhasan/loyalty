<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProgramItemRequest;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;

/** Services/products that earn a stamp. When a program has active items, staff pick one per stamp. */
class ProgramItemController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function store(ProgramItemRequest $request, LoyaltyProgram $program): RedirectResponse
    {
        $item = $program->items()->create([...$request->itemData(), 'business_id' => $program->business_id]);
        $this->audit->log('program_item.created', $item, ['program_id' => $program->id, 'name' => $item->getTranslations('name')]);

        return back()->with('success', __('Service added.'));
    }

    public function update(ProgramItemRequest $request, LoyaltyProgram $program, LoyaltyProgramItem $item): RedirectResponse
    {
        abort_unless($item->program_id === $program->id, 404);

        $item->update($request->itemData());
        $this->audit->log('program_item.updated', $item, $item->getChanges());

        return back()->with('success', __('Service saved.'));
    }

    public function destroy(LoyaltyProgram $program, LoyaltyProgramItem $item): RedirectResponse
    {
        $this->authorize('update', $program);
        abort_unless($item->program_id === $program->id, 404);

        $item->delete();
        $this->audit->log('program_item.deleted', $item, ['program_id' => $program->id]);

        return back()->with('success', __('Service removed.'));
    }
}
