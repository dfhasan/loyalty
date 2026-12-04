<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProgramItemRequest;
use App\Http\Resources\ProgramItemResource;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Services\Programs\ProgramManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProgramItemController extends Controller
{
    public function __construct(private ProgramManager $programs) {}

    public function index(LoyaltyProgram $program): AnonymousResourceCollection
    {
        $this->authorize('update', $program);

        return ProgramItemResource::collection($program->items()->orderBy('id')->get());
    }

    public function store(ProgramItemRequest $request, LoyaltyProgram $program): JsonResponse
    {
        return ProgramItemResource::make($this->programs->addItem($program, $request->itemData()))->response()->setStatusCode(201);
    }

    public function update(ProgramItemRequest $request, LoyaltyProgram $program, LoyaltyProgramItem $item): ProgramItemResource
    {
        abort_unless($item->program_id === $program->id, 404);
        $this->programs->updateItem($item, $request->itemData());

        return ProgramItemResource::make($item);
    }

    public function destroy(LoyaltyProgram $program, LoyaltyProgramItem $item): Response
    {
        $this->authorize('update', $program);
        abort_unless($item->program_id === $program->id, 404);
        $this->programs->removeItem($item);

        return response()->noContent();
    }
}
