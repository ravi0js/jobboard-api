<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Job;
use App\Models\Category;

class JobTest extends TestCase
{
    // ── Public ───────────────────────────────────────────

    public function test_anyone_can_list_jobs(): void
    {
        Job::factory(5)->create();

        $response = $this->getJson('/api/jobs');

        $response->assertStatus(200)
                 ->assertJsonStructure(['data', 'total', 'per_page']);
    }

    public function test_jobs_can_be_filtered_by_location(): void
    {
        Job::factory()->create(['location' => 'Bangalore', 'status' => 'open']);
        Job::factory()->create(['location' => 'Mumbai',    'status' => 'open']);

        $response = $this->getJson('/api/jobs?location=Bangalore');

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('total'));
    }

    public function test_jobs_can_be_filtered_by_type(): void
    {
        Job::factory()->create(['type' => 'remote', 'status' => 'open']);
        Job::factory()->create(['type' => 'full-time', 'status' => 'open']);

        $response = $this->getJson('/api/jobs?type=remote');

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('total'));
    }

    public function test_anyone_can_view_single_job(): void
    {
        $job = Job::factory()->create();

        $response = $this->getJson("/api/jobs/{$job->id}");

        $response->assertStatus(200)
                 ->assertJsonFragment(['title' => $job->title]);
    }

    // ── Employer ─────────────────────────────────────────

    public function test_employer_can_create_job(): void
    {
        [$employer] = $this->actingAsEmployer();
        $category   = Category::factory()->create();

        $response = $this->postJson('/api/jobs', [
            'category_id' => $category->id,
            'title'       => 'Senior PHP Developer',
            'description' => 'We need a strong PHP developer.',
            'location'    => 'Bangalore',
            'type'        => 'full-time',
            'salary_min'  => 800000,
            'salary_max'  => 1200000,
        ]);

        $response->assertStatus(201)
                 ->assertJsonFragment(['title' => 'Senior PHP Developer']);
    }

    public function test_candidate_cannot_create_job(): void
    {
        [$candidate] = $this->actingAsCandidate();
        $category    = Category::factory()->create();

        $response = $this->postJson('/api/jobs', [
            'category_id' => $category->id,
            'title'       => 'Unauthorized Job',
            'description' => 'Should not work.',
            'location'    => 'Bangalore',
            'type'        => 'full-time',
        ]);

        $response->assertStatus(403);
    }

    public function test_employer_can_update_own_job(): void
    {
        [$employer] = $this->actingAsEmployer();
        $job = Job::factory()->create(['user_id' => $employer->id]);

        $response = $this->putJson("/api/jobs/{$job->id}", [
            'title' => 'Updated Title',
        ]);

        $response->assertStatus(200)
                 ->assertJsonFragment(['title' => 'Updated Title']);
    }

    public function test_employer_cannot_update_others_job(): void
    {
        [$employer] = $this->actingAsEmployer();
        $otherJob   = Job::factory()->create();

        $response = $this->putJson("/api/jobs/{$otherJob->id}", [
            'title' => 'Hacked Title',
        ]);

        $response->assertStatus(403);
    }

    public function test_employer_can_delete_own_job(): void
    {
        [$employer] = $this->actingAsEmployer();
        $job = Job::factory()->create(['user_id' => $employer->id]);

        $response = $this->deleteJson("/api/jobs/{$job->id}");
        $response->assertStatus(200);

        $this->assertDatabaseMissing('jobs', ['id' => $job->id]);
    }

    public function test_employer_cannot_delete_others_job(): void
    {
        $this->actingAsEmployer();
        $job = Job::factory()->create();

        $this->deleteJson("/api/jobs/{$job->id}")->assertStatus(403);
        $this->assertDatabaseHas('jobs', ['id' => $job->id]);
    }

    public function test_admin_can_delete_any_job(): void
    {
        $this->actingAsAdmin();
        $job = Job::factory()->create();

        $this->deleteJson("/api/jobs/{$job->id}")->assertStatus(200);
        $this->assertDatabaseMissing('jobs', ['id' => $job->id]);
    }

    public function test_candidate_cannot_delete_job(): void
    {
        $this->actingAsCandidate();
        $job = Job::factory()->create();

        $this->deleteJson("/api/jobs/{$job->id}")->assertStatus(403);
        $this->assertDatabaseHas('jobs', ['id' => $job->id]);
    }

    // ── Caching ──────────────────────────────────────────

    public function test_cached_job_responses_match_the_first_response(): void
    {
        $job = Job::factory()->create();

        foreach (['/api/jobs', "/api/jobs/{$job->id}"] as $url) {
            $first  = $this->getJson($url)->assertStatus(200)->json();
            $cached = $this->getJson($url)->assertStatus(200)->json();

            $this->assertSame($first, $cached);
            $this->assertStringContainsString($job->title, json_encode($cached, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_updating_a_job_refreshes_cached_responses(): void
    {
        [$employer] = $this->actingAsEmployer();
        $job = Job::factory()->create(['user_id' => $employer->id]);
        $this->getJson('/api/jobs');
        $this->getJson("/api/jobs/{$job->id}");

        $this->putJson("/api/jobs/{$job->id}", ['title' => 'New Title'])->assertStatus(200);

        $this->getJson('/api/jobs')->assertJsonPath('data.0.title', 'New Title');
        $this->getJson("/api/jobs/{$job->id}")->assertJsonPath('title', 'New Title');
    }

    // ── Ownership and input ──────────────────────────────

    public function test_employer_cannot_reassign_job_to_another_user(): void
    {
        [$employer] = $this->actingAsEmployer();
        $other = $this->createEmployer();
        $job   = Job::factory()->create(['user_id' => $employer->id]);

        $this->putJson("/api/jobs/{$job->id}", ['user_id' => $other->id]);

        $this->assertDatabaseHas('jobs', ['id' => $job->id, 'user_id' => $employer->id]);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->getJson('/api/jobs?search[]=a')->assertStatus(422);
        $this->getJson('/api/jobs?type=bogus')->assertStatus(422);
    }

    // ── Expiry ───────────────────────────────────────────

    public function test_expiry_date_is_saved(): void
    {
        $this->actingAsEmployer();
        $date = now()->addDays(10)->toDateString();

        $id = $this->postJson('/api/jobs', [
            'category_id' => Category::factory()->create()->id,
            'title'       => 'PHP Developer',
            'description' => 'Description',
            'location'    => 'Bangalore',
            'type'        => 'remote',
            'expires_at'  => $date,
        ])->assertStatus(201)->json('job.id');

        $this->assertSame($date, Job::find($id)->expires_at->toDateString());
    }

    public function test_expired_jobs_are_not_listed(): void
    {
        Job::factory()->create(['expires_at' => now()->subDay()]);
        $open = Job::factory()->create(['expires_at' => null]);

        $this->getJson('/api/jobs')
             ->assertJsonPath('total', 1)
             ->assertJsonPath('data.0.id', $open->id);
    }
}
