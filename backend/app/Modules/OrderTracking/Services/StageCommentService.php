<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageComment;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StageCommentService
{
    /**
     * @param  list<int>  $mentions  already checked against the stage's assignees
     */
    public function add(Deal $deal, string $stage, User $actor, string $body, array $mentions): array
    {
        $comment = DB::transaction(function () use ($deal, $stage, $actor, $body, $mentions): StageComment {
            $comment = StageComment::create([
                'deal_id' => $deal->deal_id,
                'stage' => $stage,
                'user_id' => $actor->getKey(),
                'body' => $body,
                'mentioned_user_ids' => $mentions,
            ]);

            $payload = ['comment_id' => $comment->comment_id, 'mentioned_user_ids' => $mentions];
            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => $stage,
                'event_type' => 'comment.added',
                'actor_user_id' => $actor->getKey(),
                'payload' => $payload,
            ]);

            DB::afterCommit(function () use ($deal, $stage, $actor, $payload): void {
                event(new TrackingActionCompleted($deal, $stage, $actor, 'comment.added', $payload));
            });

            return $comment;
        });

        return $this->shape($comment);
    }

    public function shape(StageComment $comment): array
    {
        $comment->loadMissing('user');
        $names = User::whereIn('id', $comment->mentioned_user_ids)->pluck('name', 'id');

        return [
            'comment_id' => $comment->comment_id,
            'deal_id' => $comment->deal_id,
            'stage' => $comment->stage,
            'body' => $comment->body,
            'user' => ['id' => $comment->user->id, 'name' => $comment->user->name],
            'mentions' => array_map(fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? null], $comment->mentioned_user_ids),
            'created_at' => $comment->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
