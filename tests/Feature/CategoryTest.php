<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Job;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    public function test_anyone_can_list_categories_repeatedly(): void
    {
        $job = Job::factory()->create();

        // The second request is served from the cache.
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/categories')
                 ->assertStatus(200)
                 ->assertJsonPath('0.id', $job->category_id)
                 ->assertJsonPath('0.jobs_count', 1);
        }
    }

    public function test_admin_can_create_category_and_list_is_refreshed(): void
    {
        $this->actingAsAdmin();
        $this->getJson('/api/categories')->assertJsonCount(0);

        $this->postJson('/api/categories', ['name' => 'Data Science'])
             ->assertStatus(201)
             ->assertJsonPath('category.slug', 'data-science');

        $this->getJson('/api/categories')->assertJsonCount(1);
    }

    public function test_duplicate_name_or_slug_is_rejected(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/categories', ['name' => 'C'])->assertStatus(201);

        $this->postJson('/api/categories', ['name' => 'C'])->assertStatus(422);
        $this->postJson('/api/categories', ['name' => 'C++'])->assertStatus(422);
    }

    public function test_non_admin_cannot_manage_categories(): void
    {
        $category = Category::factory()->create();
        $this->actingAsEmployer();

        $this->postJson('/api/categories', ['name' => 'Nope'])->assertStatus(403);
        $this->deleteJson("/api/categories/{$category->id}")->assertStatus(403);
    }

    public function test_admin_can_delete_empty_category(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create();

        $this->deleteJson("/api/categories/{$category->id}")->assertStatus(200);
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_category_with_jobs_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $job = Job::factory()->create();

        $this->deleteJson("/api/categories/{$job->category_id}")->assertStatus(409);
        $this->assertDatabaseHas('jobs', ['id' => $job->id]);
    }
}
