<?php

namespace Tests\Feature\OrderTracking;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageEvent;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CommentsTest extends TestCase
{
    use RefreshDatabase;

    private const COMMENT_KEYS = ['comment_id', 'deal_id', 'stage', 'body', 'user', 'mentions', 'created_at'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ac284_comment_with_mention_is_stored_and_listed_for_the_mentioned_user(): void
    {
        $author = $this->assigned('invoice');
        $driver = $this->assigned('delivery', 'Delivery Driver');
        $deal = $this->deal();
        Event::fake([TrackingActionCompleted::class]);

        $response = $this->comment($author, $deal, 'delivery', [
            'body' => "  Please   bring\u{00A0}the ladder  ",
            'mentions' => [$driver->id],
        ])->assertCreated();

        $this->assertSame(self::COMMENT_KEYS, array_keys($response->json()));
        $this->assertSame($deal->deal_id, $response->json('deal_id'));
        $this->assertSame('delivery', $response->json('stage'));
        $this->assertSame('Please bring the ladder', $response->json('body'));
        $this->assertSame(['id' => $author->id, 'name' => $author->name], $response->json('user'));
        $this->assertSame([['id' => $driver->id, 'name' => 'Delivery Driver']], $response->json('mentions'));
        $this->assertSame('2026-12-21 10:00:00', $response->json('created_at'));

        $commentId = $response->json('comment_id');
        $this->assertDatabaseHas('stage_comments', ['comment_id' => $commentId, 'stage' => 'delivery', 'user_id' => $author->id]);

        $event = StageEvent::where('deal_id', $deal->deal_id)->where('event_type', 'comment.added')->firstOrFail();
        $this->assertSame('delivery', $event->stage);
        $this->assertSame($author->id, $event->actor_user_id);
        $this->assertSame(['comment_id' => $commentId, 'mentioned_user_ids' => [$driver->id]], $event->payload);
        Event::assertDispatched(TrackingActionCompleted::class);

        $mentions = $this->actingAs($driver)->getJson('/api/v1/order-tracking/mentions')->assertOk();
        $this->assertSame([$commentId], array_column($mentions->json('data'), 'comment_id'));
        $this->assertSame($deal->deal_number, $mentions->json('data.0.deal_number'));
        $this->assertSame(1, $mentions->json('meta.total'));
        $this->assertSame(15, $mentions->json('meta.per_page'));

        $timeline = $this->actingAs($author)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/timeline")->assertOk();
        $this->assertContains('comment.added', array_column($timeline->json('data.timeline'), 'type'));
    }

    public function test_ac285_invalid_comments_return_422_and_write_nothing(): void
    {
        $author = $this->assigned('invoice');
        $unassigned = $this->assigned('purchasing');
        $deal = $this->deal();
        $many = collect(range(1, 11))->map(fn () => $this->assigned('delivery')->id)->all();

        foreach ([
            ['body' => 'Hi', 'mentions' => [$unassigned->id]],
            ['body' => '   '],
            ['body' => str_repeat('a', 2001)],
            ['body' => 'Hi', 'mentions' => $many],
        ] as $data) {
            $this->comment($author, $deal, 'delivery', $data)->assertUnprocessable();
        }

        $this->assertSame(0, DB::table('stage_comments')->count());
        $this->assertSame(0, StageEvent::where('event_type', 'comment.added')->count());
    }

    public function test_ac286_access_rules_and_unknown_stage(): void
    {
        $deal = $this->deal();
        $outsider = $this->actor('employee');

        $this->comment($outsider, $deal, 'delivery', ['body' => 'Hi'])->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/comments")->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/delivery/assignees")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/delivery/comments", ['body' => 'Hi'])->assertUnauthorized();
        $this->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/comments")->assertUnauthorized();
        $this->getJson('/api/v1/order-tracking/mentions')->assertUnauthorized();

        $viewer = $this->assigned('invoice');
        $this->comment($viewer, $deal, 'warehouse', ['body' => 'Hi'])->assertNotFound();
        $this->actingAs($viewer)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/warehouse/assignees")->assertNotFound();
        $this->assertSame(0, DB::table('stage_comments')->count());
    }

    public function test_ac287_comments_are_listed_oldest_first_and_filter_by_stage(): void
    {
        $author = $this->assigned('invoice');
        $deal = $this->deal();

        $first = $this->comment($author, $deal, 'invoice', ['body' => 'First'])->json('comment_id');
        Carbon::setTestNow(Carbon::parse('2026-12-21 11:00:00'));
        $second = $this->comment($author, $deal, 'delivery', ['body' => 'Second'])->json('comment_id');

        $all = $this->actingAs($author)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/comments")->assertOk();
        $this->assertSame([$first, $second], array_column($all->json('data'), 'comment_id'));
        $this->assertSame(self::COMMENT_KEYS, array_keys($all->json('data.0')));

        $filtered = $this->actingAs($author)->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/comments?stage=delivery")->assertOk();
        $this->assertSame([$second], array_column($filtered->json('data'), 'comment_id'));
    }

    public function test_ac288_mentions_on_deals_the_caller_can_no_longer_view_are_hidden(): void
    {
        $author = $this->assigned('invoice');
        $driver = $this->assigned('delivery');
        $deal = $this->deal();

        $this->comment($author, $deal, 'delivery', ['body' => 'Hi', 'mentions' => [$driver->id]])->assertCreated();
        StageAssignment::where('user_id', $driver->id)->get()->each->delete();

        $response = $this->actingAs($driver)->getJson('/api/v1/order-tracking/mentions')->assertOk();
        $this->assertSame([], $response->json('data'));
    }

    public function test_ac289_assignees_are_listed_by_name(): void
    {
        $viewer = $this->assigned('invoice');
        $zed = $this->assigned('delivery', 'Zed Driver');
        $amy = $this->assigned('delivery', 'Amy Helper');
        $deal = $this->deal();

        $response = $this->actingAs($viewer)
            ->getJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/delivery/assignees")
            ->assertOk();

        $this->assertSame([
            ['id' => $amy->id, 'name' => 'Amy Helper'],
            ['id' => $zed->id, 'name' => 'Zed Driver'],
        ], $response->json('data'));
    }

    private function comment(User $actor, Deal $deal, string $stage, array $data): TestResponse
    {
        return $this->actingAs($actor)
            ->postJson("/api/v1/order-tracking/deals/{$deal->deal_id}/stages/{$stage}/comments", $data);
    }

    private function actor(string $roleName, ?string $name = null): User
    {
        return User::factory()->create(array_filter([
            'role_id' => Role::where('role_name', $roleName)->value('role_id'),
            'status' => 'active',
            'name' => $name,
        ]));
    }

    private function assigned(string $stage, ?string $name = null): User
    {
        $user = $this->actor('employee', $name);
        StageAssignment::create(['user_id' => $user->id, 'stage' => $stage]);

        return $user;
    }

    private function deal(): Deal
    {
        $deal = Deal::create([
            'deal_number' => 'Comment Deal '.uniqid(),
            'bitrix_client_ref' => 'comment-client-'.uniqid(),
            'status' => 'active',
            'imported_at' => now(),
        ]);

        $deal->stages()->createMany([
            ['stage' => 'accounting', 'status' => 'done'],
            ['stage' => 'invoice', 'status' => 'done'],
            ['stage' => 'delivery', 'status' => 'in_progress'],
        ]);

        return $deal;
    }
}
