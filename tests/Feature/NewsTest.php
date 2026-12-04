<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\NewsArticle;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    // --- Public endpoints ---------------------------------------------------

    public function test_public_index_only_returns_published_articles(): void
    {
        NewsArticle::factory()->published()->count(2)->create();
        NewsArticle::factory()->create(); // draft

        $response = $this->getJson('/api/v1/news');

        $response->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_public_show_returns_404_for_a_draft_article(): void
    {
        $draft = NewsArticle::factory()->create();

        $this->getJson("/api/v1/news/{$draft->slug}")
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_public_show_returns_a_published_article_by_slug(): void
    {
        $article = NewsArticle::factory()->published()->create();

        $this->getJson("/api/v1/news/{$article->slug}")
            ->assertOk()
            ->assertJsonPath('data.slug', $article->slug);
    }

    // --- Admin CRUD (Content Manager) ---------------------------------------

    public function test_a_content_manager_can_create_update_and_delete_an_article(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $create = $this->post('/api/v1/admin/news', [
            'title' => 'New Tournament Announced',
            'body' => 'Body text.',
            'category' => 'Tournament',
            'cover_image' => UploadedFile::fake()->image('cover.jpg'),
        ], ['Accept' => 'application/json']);

        $create->assertStatus(201)
            ->assertJsonPath('data.title', 'New Tournament Announced')
            ->assertJsonPath('data.status', 'draft');

        $id = $create->json('data.id');
        Storage::disk('public')->assertExists(NewsArticle::find($id)->cover_image_path);

        $this->patchJson("/api/v1/admin/news/{$id}", ['title' => 'Updated Title'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Title');

        $this->deleteJson("/api/v1/admin/news/{$id}")->assertOk();
        $this->assertDatabaseMissing('news_articles', ['id' => $id]);
    }

    public function test_publishing_sets_published_at_and_cannot_be_repeated(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $article = NewsArticle::factory()->create();

        $this->postJson("/api/v1/admin/news/{$article->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonMissing(['published_at' => null]);

        $this->postJson("/api/v1/admin/news/{$article->id}/publish")
            ->assertStatus(400)
            ->assertJsonPath('message', 'This article is already published.');
    }

    public function test_admin_index_includes_drafts_and_super_admin_is_also_allowed(): void
    {
        NewsArticle::factory()->published()->create();
        NewsArticle::factory()->create();

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));

        $this->getJson('/api/v1/admin/news')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_club_account_cannot_manage_news(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::Club));

        $this->getJson('/api/v1/admin/news')->assertStatus(403);
        $this->postJson('/api/v1/admin/news', ['title' => 'x', 'body' => 'y'])->assertStatus(403);
    }

    public function test_guest_cannot_reach_admin_endpoints(): void
    {
        $this->getJson('/api/v1/admin/news')->assertStatus(401);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}
