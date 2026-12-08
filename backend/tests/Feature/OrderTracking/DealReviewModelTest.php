<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\Deal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DealReviewModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_ot_ac_deal_review_is_one_to_one_with_a_unique_deal_id(): void
    {
        $this->assertTrue(
            Schema::hasTable('deal_reviews'),
            'The Accounting review table must be migrated.',
        );

        $uniqueIndexes = array_values(array_filter(
            Schema::getIndexes('deal_reviews'),
            fn (array $index): bool => $index['unique'] && !$index['primary'],
        ));

        $this->assertSame([['deal_id']], array_column($uniqueIndexes, 'columns'));
    }

    public function test_ot_ac_deal_review_and_deal_relations_resolve(): void
    {
        $reviewClass = 'App\\Models\\OrderTracking\\DealReview';
        $this->assertTrue(class_exists($reviewClass), 'The DealReview model must exist.');

        $review = new $reviewClass();
        $relations = [
            'deal' => [BelongsTo::class, Deal::class],
            'validator' => [BelongsTo::class, \App\Models\User::class],
            'approver' => [BelongsTo::class, \App\Models\User::class],
            'paymentMode' => [BelongsTo::class, \App\Models\OrderTracking\PaymentMode::class],
            'paymentTerm' => [BelongsTo::class, \App\Models\OrderTracking\PaymentTerm::class],
            'vatType' => [BelongsTo::class, \App\Models\OrderTracking\VatType::class],
            'withholdingRate' => [BelongsTo::class, \App\Models\OrderTracking\WithholdingRate::class],
        ];

        foreach ($relations as $method => [$relationType, $relatedType]) {
            $relation = $review->{$method}();
            $this->assertInstanceOf($relationType, $relation, "{$method} must be a relation.");
            $this->assertInstanceOf($relatedType, $relation->getRelated());
        }

        $this->assertInstanceOf(HasOne::class, (new Deal())->review());
        $this->assertInstanceOf($reviewClass, (new Deal())->review()->getRelated());
    }
}
