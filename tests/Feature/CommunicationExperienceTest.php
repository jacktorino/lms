<?php

namespace Tests\Feature;

use App\Models\AppAnnouncement;
use App\Models\DirectMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommunicationExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_publish_announcements_for_verified_learners(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $student = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);

        $this->actingAs($admin)
            ->post(route('announcements.store'), [
                'title' => 'Welcome',
                'body' => "The new term starts Monday.\nCheck your courses.",
            ])
            ->assertRedirect(route('announcements.index'));

        $announcement = AppAnnouncement::query()->firstOrFail();
        $this->assertSame($admin->id, $announcement->author_id);

        $this->actingAs($student)
            ->get(route('announcements.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('communications/announcements')
                ->where('announcements.0.title', 'Welcome')
                ->where('announcements.0.author', $admin->name));

        $this->actingAs($student)
            ->post(route('announcements.store'), [
                'title' => 'Unauthorized',
                'body' => 'Students cannot publish official announcements.',
            ])
            ->assertForbidden();
    }

    public function test_messages_are_private_to_their_two_participants(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $sender = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);
        $outsider = User::factory()->create(['role' => 'student', 'email_verified_at' => now()]);

        $this->actingAs($sender)
            ->post(route('messages.store', $admin), ['body' => 'I need help with my course.'])
            ->assertRedirect(route('messages.show', $admin));

        $message = DirectMessage::query()->firstOrFail();
        $this->assertSame($sender->id, $message->sender_id);
        $this->assertSame($admin->id, $message->recipient_id);

        $this->actingAs($admin)
            ->get(route('messages.show', $sender))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('communications/conversation')
                ->where('participant.id', $sender->id)
                ->where('messages.0.body', 'I need help with my course.')
                ->where('messages.0.is_mine', false));

        $this->actingAs($outsider)
            ->get(route('messages.show', $sender))
            ->assertNotFound();

        $this->actingAs($outsider)
            ->get(route('messages.show', $admin))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('participant.id', $admin->id)
                ->has('messages', 0));

        $this->actingAs($outsider)
            ->get(route('messages.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('communications/inbox')
                ->has('conversations', 0));
    }
}
