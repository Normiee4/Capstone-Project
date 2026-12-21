<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageComment;
use App\Models\User;
use App\Modules\OrderTracking\Services\StageCommentService;
use App\Modules\OrderTracking\Services\TextSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    use PaginatesJson;

    private const STAGES = ['lead_crm', 'accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection'];

    public function __construct(
        private readonly StageCommentService $comments,
    ) {}

    public function store(Request $request, Deal $deal, string $stage): JsonResponse
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        if (is_string($request->input('body'))) {
            $request->merge(['body' => TextSanitizer::sanitize($request->input('body'))]);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'mentions' => ['nullable', 'array', 'max:10'],
            'mentions.*' => ['integer', 'distinct', Rule::exists('stage_assignments', 'user_id')->where('stage', $stage)],
        ]);

        $mentions = array_map('intval', $validated['mentions'] ?? []);

        return response()->json($this->comments->add($deal, $stage, $actor, $validated['body'], $mentions), 201);
    }

    public function index(Request $request, Deal $deal): JsonResponse
    {
        $validated = $request->validate(['stage' => ['nullable', Rule::in(self::STAGES)]]);

        $comments = StageComment::with('user')
            ->where('deal_id', $deal->deal_id)
            ->when($validated['stage'] ?? null, fn ($query, $stage) => $query->where('stage', $stage))
            ->orderBy('created_at')
            ->orderBy('comment_id')
            ->get();

        return response()->json(['data' => $comments->map($this->comments->shape(...))->values()]);
    }

    public function assignees(Deal $deal, string $stage): JsonResponse
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);

        $users = User::whereIn('id', StageAssignment::where('stage', $stage)->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $users->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])]);
    }

    public function mentions(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $page = StageComment::with(['user', 'deal'])
            ->whereJsonContains('mentioned_user_ids', $actor->getKey())
            ->whereHas('deal', fn ($query) => $query->visibleTo($actor))
            ->orderByDesc('created_at')
            ->orderByDesc('comment_id')
            ->paginate(15);

        return $this->paginated($page, fn (StageComment $comment): array => [
            ...$this->comments->shape($comment),
            'deal_number' => $comment->deal->deal_number,
        ]);
    }
}
