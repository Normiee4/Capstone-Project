<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportModuleRecordsRequest;
use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\UpdateModuleRequest;
use App\Http\Requests\UpdateModuleStatusRequest;
use App\Http\Requests\UpdatePipelineRulesRequest;
use App\Http\Resources\ModuleResource;
use App\Models\Module;
use App\Models\User;
use App\Modules\ModuleRegistry\Services\ModuleRecordService;
use App\Modules\ModuleRegistry\Services\ModuleRegistryService;
use App\Modules\ModuleRegistry\Services\PipelineValidationService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    use AuthorizesDealRecords;

    public function __construct(
        private ModuleRegistryService $registry,
        private PipelineValidationService $pipeline,
        private ModuleRecordService $recordService,
    ) {}

    public function index(Request $request)
    {
        /** @var User $actor */
        $actor = $request->user();

        $query = Module::query()->with(['department', 'fields', 'pipelineRules']);

        if ($actor->role?->role_name !== 'super_admin') {
            $query->where('department_id', $actor->department_id);
        }

        if ($actor->role?->role_name === 'employee') {
            $query->where('status', 'active');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return ModuleResource::collection($query->paginate(15));
    }

    public function overview(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->registry->overview($request->user()),
        ]);
    }

    public function store(StoreModuleRequest $request): JsonResponse
    {
        $module = $this->registry->register(
            $request->validated(),
            $request->user(),
            $request->file('import_file'),
        );

        return (new ModuleResource($module))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Module $module): ModuleResource
    {
        $this->authorizeModuleAccess($request->user(), $module);

        return new ModuleResource($module->loadMissing(['department', 'fields', 'pipelineRules']));
    }

    public function update(UpdateModuleRequest $request, Module $module): ModuleResource
    {
        $updated = $this->registry->update($module, $request->validated());

        return new ModuleResource($updated);
    }

    public function updateStatus(UpdateModuleStatusRequest $request, Module $module): ModuleResource
    {
        $updated = $this->registry->setStatus($module, $request->validated('status'));

        return new ModuleResource($updated);
    }

    public function syncRuns(Module $module): JsonResponse
    {
        return response()->json([
            'data' => $module->syncRuns()->latest('sync_run_id')->limit(10)->get()->makeHidden('module_id'),
        ]);
    }

    public function destroy(Module $module): JsonResponse
    {
        $this->registry->delete($module);

        return response()->json(['message' => 'Module deleted successfully.']);
    }

    public function updatePipelineRules(UpdatePipelineRulesRequest $request, Module $module): ModuleResource
    {
        $updated = $this->registry->syncPipelineRules($module, $request->validated('rules'));

        return new ModuleResource($updated);
    }

    public function validatePipeline(ImportModuleRecordsRequest $request, Module $module): JsonResponse
    {
        $this->authorizeModuleAccess($request->user(), $module);

        $rows = $request->hasFile('import_file')
            ? $this->pipeline->parseCsv($request->file('import_file'))
            : $request->validated('records', []);

        return response()->json([
            'data' => $this->pipeline->validateBatch($module, $rows),
        ]);
    }

    public function import(ImportModuleRecordsRequest $request, Module $module): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        abort_unless(
            $actor->hasAction(Action::MODULES_MANAGE) || $actor->hasAction(Action::RECORDS_CREATE),
            403,
            'You are not authorized to import records into this module.',
        );
        // A module has no owner, so "own" scope can't be checked against it; its department can.
        $this->authorizeModuleAccess($actor, $module);
        $this->authorizeDealRecords($actor, $module);

        $rows = $request->hasFile('import_file')
            ? $this->pipeline->parseCsv($request->file('import_file'))
            : $request->validated('records', []);

        $result = $this->recordService->import($module, $rows, 'import', skipInvalid: true);

        if ($request->hasFile('import_file')) {
            $this->recordService->keepFiles($module, $request->file('import_file'), $result);
        }

        return response()->json([
            'data' => [
                'imported_count' => $result['imported_count'],
                'rejected_count' => $result['rejected_count'],
                'duplicate_count' => $result['duplicate_count'],
                'errors' => $result['errors'],
            ],
        ], 201);
    }

    private function authorizeModuleAccess(User $actor, Module $module): void
    {
        if ($actor->role?->role_name === 'super_admin') {
            return;
        }

        abort_unless(
            $actor->department_id !== null && (int) $actor->department_id === (int) $module->department_id,
            403,
            'You may only access modules in your own department.',
        );
    }
}
