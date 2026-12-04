<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProgramRequest;
use App\Http\Requests\Admin\UpdateProgramRequest;
use App\Http\Resources\ProgramResource;
use App\Models\LoyaltyProgram;
use App\Services\Programs\ProgramManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProgramController extends Controller
{
    public function __construct(private ProgramManager $programs) {}

    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', LoyaltyProgram::class);

        return ProgramResource::collection(LoyaltyProgram::query()->with('items')->orderBy('id')->get());
    }

    public function store(StoreProgramRequest $request): JsonResponse
    {
        $program = $this->programs->create($request->programData());

        return ProgramResource::make($program->load('items'))->response()->setStatusCode(201);
    }

    public function show(LoyaltyProgram $program): ProgramResource
    {
        $this->authorize('update', $program);

        return ProgramResource::make($program->load('items'));
    }

    public function update(UpdateProgramRequest $request, LoyaltyProgram $program): ProgramResource
    {
        $this->programs->update($program, $request->programData());

        return ProgramResource::make($program->refresh()->load('items'));
    }

    public function destroy(LoyaltyProgram $program): Response
    {
        $this->authorize('delete', $program);
        $this->programs->archive($program);

        return response()->noContent();
    }
}
