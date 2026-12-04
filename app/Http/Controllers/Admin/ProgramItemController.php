<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProgramItemRequest;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Services\Programs\ProgramManager;
use Illuminate\Http\RedirectResponse;

/** Services/products that earn a stamp. When a program has active items, staff pick one per stamp. */
class ProgramItemController extends Controller
{
    public function __construct(private ProgramManager $programs) {}

    public function store(ProgramItemRequest $request, LoyaltyProgram $program): RedirectResponse
    {
        $this->programs->addItem($program, $request->itemData());

        return back()->with('success', __('Service added.'));
    }

    public function update(ProgramItemRequest $request, LoyaltyProgram $program, LoyaltyProgramItem $item): RedirectResponse
    {
        abort_unless($item->program_id === $program->id, 404);
        $this->programs->updateItem($item, $request->itemData());

        return back()->with('success', __('Service saved.'));
    }

    public function destroy(LoyaltyProgram $program, LoyaltyProgramItem $item): RedirectResponse
    {
        $this->authorize('update', $program);
        abort_unless($item->program_id === $program->id, 404);
        $this->programs->removeItem($item);

        return back()->with('success', __('Service removed.'));
    }
}
