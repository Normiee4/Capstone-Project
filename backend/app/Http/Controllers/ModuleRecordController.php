<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModuleRecordRequest;
use App\Http\Requests\UpdateModuleRecordRequest;
use App\Http\Resources\ModuleRecordResource;
use App\Models\Module;
use App\Models\ModuleRecord;
use App\Models\User;
use App\Modules\ModuleRegistry\Services\ModuleRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleRecordController extends Controller
{
    use AuthorizesDealRecords;

    public function __construct(private ModuleRecordService $recordService) {}

    public function index(Request $request, Module $module)
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->authorizeDepartmentAccess($actor, $module);

        $query = $module->records()->latest('record_id');

        if ($actor->role?->role_name === 'employee') {
            $query->where('assigned_to', $actor->id);
        }

        return ModuleRecordResource::collection($query->paginate(15));
    }

    public function store(StoreModuleRecordRequest $request, Module $module): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->authorizeDepartmentAccess($actor, $module);
        $this->authorizeDealRecords($actor, $module);

        $record = $this->recordService->create($module, $request->validated(), $actor);

        return (new ModuleRecordResource($record))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateModuleRecordRequest $request, Module $module, ModuleRecord $record): ModuleRecordResource
    {
        abort_if((int) $record->module_id !== (int) $module->module_id, 404);
        $this->authorizeDealRecords($request->user(), $module);

        $updated = $this->recordService->update($module, $record, $request->validated());

        return new ModuleRecordResource($updated);
    }

    public function archive(Module $module, ModuleRecord $record): ModuleRecordResource
    {
        abort_if((int) $record->module_id !== (int) $module->module_id, 404);

        $archived = $this->recordService->archive($record);

        return new ModuleRecordResource($archived);
    }

    private function authorizeDepartmentAccess(User $actor, Module $module): void
    {
        if ($actor->role?->role_name === 'super_admin') {
            return;
        }

        abort_unless(
            $actor->department_id !== null && (int) $actor->department_id === (int) $module->department_id,
            403,
            'You may only access records for modules in your own department.',
        );
    }
}
