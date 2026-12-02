<?php

use App\Ai\Agents\EmailVoiceWriter;
use App\Enums\AnalysisStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectAnalysis;
use App\Models\User;
use App\Support\CurrentProject;

it('shows every writing-tone box together, one per network', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create([
        'prompt_instructions' => 'Write in French.',
        'linkedin_prompt_instructions' => 'Be punchy.',
        'x_prompt_instructions' => 'No hashtags.',
    ]);
    app(CurrentProject::class)->set($project);

    $this->actingAs($user)
        ->get(route('settings.ai-instructions.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('promptInstructions', 'Write in French.')
            ->where('postInstructions.linkedin', 'Be punchy.')
            ->where('postInstructions.x', 'No hashtags.')
            ->where('postInstructions.bluesky', null));
});

it("sets the current project's email writing instructions", function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create();
    app(CurrentProject::class)->set($project);

    $this->actingAs($user)
        ->put(route('settings.ai-instructions.emails.update'), ['prompt_instructions' => 'Write in French. Never use emoji.'])
        ->assertRedirect(route('settings.ai-instructions.edit'));

    expect($project->fresh()->prompt_instructions)->toBe('Write in French. Never use emoji.');
});

it('rejects email instructions over the length limit', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create();
    app(CurrentProject::class)->set($project);

    $this->actingAs($user)
        ->put(route('settings.ai-instructions.emails.update'), ['prompt_instructions' => str_repeat('a', 2001)])
        ->assertInvalid('prompt_instructions');
});

it('clears the project email voice and refreshes the onboarding page', function () {
    [$user, $project] = sender();
    $project->update(['prompt_instructions' => 'Write in short paragraphs.']);

    $onboarding = route('onboarding', ['project' => $project->slug]);
    $this->actingAs($user)
        ->from($onboarding)
        ->put(route('settings.ai-instructions.emails.update'), ['prompt_instructions' => ''], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect($onboarding);

    expect($project->fresh()->prompt_instructions)->toBeNull();
    $this->get($onboarding)->assertInertia(fn ($page) => $page->where('promptInstructions', null));
});

it('offers the website suggestion as a draft without replacing an explicit email voice', function () {
    [$user, $project] = sender();
    $project->update(['prompt_instructions' => 'Use short paragraphs.']);
    ProjectAnalysis::factory()->for($project)->create(['summary' => [
        'email_voice_site' => $project->url,
        'email_voice_suggestion' => 'Use the language of the workshop.',
    ]]);
    ProjectAnalysis::factory()->for($project)->create([
        'status' => AnalysisStatus::Failed,
        'summary' => null,
    ]);

    $this->actingAs($user)
        ->get(route('settings.ai-instructions.edit'))
        ->assertInertia(fn ($page) => $page->where('emailVoiceSuggestion', 'Use the language of the workshop.'));

    $project->update(['url' => 'https://other.example']);
    $this->get(route('settings.ai-instructions.edit'))
        ->assertInertia(fn ($page) => $page->where('emailVoiceSuggestion', null));
    expect($project->fresh()->prompt_instructions)->toBe('Use short paragraphs.');
});

it('suggests a voice from project knowledge when asked', function () {
    [$user, $project] = sender();
    $project->update(['knowledge_base' => ['what_it_does' => 'Manages takeaway orders.']]);
    EmailVoiceWriter::fake([['suggestion' => 'Ask a short question about taking orders.']]);

    $this->actingAs($user)
        ->postJson(route('settings.ai-instructions.emails.draft'), ['mode' => 'suggestion'])
        ->assertOk()
        ->assertExactJson(['suggestion' => 'Ask a short question about taking orders.']);

    EmailVoiceWriter::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'Manages takeaway orders.'));
});

it('previews unsaved writing guidance without saving it or creating an outbound email', function () {
    [$user, $project] = sender();
    $project->update([
        'knowledge_base' => ['what_it_does' => 'Manages takeaway orders.'],
        'prompt_instructions' => 'Use short paragraphs.',
    ]);
    EmailVoiceWriter::fake([['subject' => 'Vos commandes', 'body' => 'Bonjour, comment prenez-vous les commandes à emporter ?']]);

    $this->actingAs($user)
        ->postJson(route('settings.ai-instructions.emails.draft'), [
            'mode' => 'preview',
            'prompt_instructions' => 'Vouvoyez, avec des mots simples.',
        ])
        ->assertOk()
        ->assertExactJson(['subject' => 'Vos commandes', 'body' => 'Bonjour, comment prenez-vous les commandes à emporter ?']);

    EmailVoiceWriter::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'Vouvoyez, avec des mots simples.'));
    expect($project->fresh()->prompt_instructions)->toBe('Use short paragraphs.');
    $this->assertDatabaseEmpty('messages');
});

it('refuses to draft email voice before the project has a product description', function () {
    [$user, $project] = sender();
    $project->update(['knowledge_base' => null]);
    EmailVoiceWriter::fake()->preventStrayPrompts();

    $this->actingAs($user)
        ->postJson(route('settings.ai-instructions.emails.draft'), ['mode' => 'suggestion'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mode');

    EmailVoiceWriter::assertNeverPrompted();
});

it('refuses to draft email voice for a project outside the organization', function () {
    [$user] = sender();
    $other = Project::factory()->create();
    EmailVoiceWriter::fake()->preventStrayPrompts();

    $this->actingAs($user)
        ->postJson(route('settings.ai-instructions.emails.draft', ['project' => $other->slug]), ['mode' => 'preview'])
        ->assertNotFound();

    EmailVoiceWriter::assertNeverPrompted();
});

it('saves one network\'s tone box without touching the others', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create(['x_prompt_instructions' => 'No hashtags.']);
    app(CurrentProject::class)->set($project);

    $this->actingAs($user)
        ->put(route('settings.ai-instructions.posts.update', 'linkedin'), ['instructions' => 'Be punchy.'])
        ->assertRedirect(route('settings.ai-instructions.edit'));

    $this->actingAs($user)
        ->put(route('settings.ai-instructions.posts.update', 'linkedin'), ['instructions' => str_repeat('a', 2001)])
        ->assertSessionHasErrors('instructions');

    expect($project->fresh())
        ->linkedin_prompt_instructions->toBe('Be punchy.')
        ->x_prompt_instructions->toBe('No hashtags.');
});

it('allows clearing a tone box', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create(['bluesky_prompt_instructions' => 'Old.']);
    app(CurrentProject::class)->set($project);

    $this->actingAs($user)->put(route('settings.ai-instructions.posts.update', 'bluesky'), ['instructions' => '']);

    expect($project->fresh()->bluesky_prompt_instructions)->toBeNull();
});
