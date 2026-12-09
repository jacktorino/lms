<?php

namespace App\Http\Controllers;

use App\Models\AppAnnouncement;
use App\Models\DirectMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CommunicationController extends Controller
{
    public function announcements(Request $request): Response
    {
        $user = $request->user();
        $announcements = AppAnnouncement::query()
            ->where('published_at', '<=', now())
            ->with('author:id,name')
            ->orderByDesc('published_at')
            ->limit(100)
            ->get()
            ->map(fn (AppAnnouncement $announcement): array => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'author' => $announcement->author?->name ?? 'Learning team',
                'published_at' => $announcement->published_at->toIso8601String(),
            ])
            ->all();

        return Inertia::render('communications/announcements', [
            'announcements' => $announcements,
            'is_admin' => $user->isAdmin(),
            'store_url' => route('announcements.store'),
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        AppAnnouncement::query()->create([
            'author_id' => $request->user()->id,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'published_at' => now(),
        ]);

        return to_route('announcements.index')->with('success', 'Announcement published.');
    }

    public function inbox(Request $request): Response
    {
        $user = $request->user();
        $this->authorizeMessagingRole($user);

        $messages = DirectMessage::query()
            ->where(fn (Builder $query) => $query
                ->where('sender_id', $user->id)
                ->orWhere('recipient_id', $user->id))
            ->with(['sender:id,name,role', 'recipient:id,name,role'])
            ->orderByDesc('created_at')
            ->limit(500)
            ->get();

        $conversations = [];
        foreach ($messages as $message) {
            $other = $message->sender_id === $user->id
                ? $message->recipient
                : $message->sender;
            if (! $other || isset($conversations[$other->id])) {
                continue;
            }

            $conversations[$other->id] = [
                'id' => $other->id,
                'name' => $other->name,
                'role' => $other->role,
                'last_message' => $message->body,
                'sent_at' => $message->created_at->toIso8601String(),
                'url' => route('messages.show', $other),
            ];
        }

        $administrators = $user->role === 'student'
            ? User::query()->where('role', 'admin')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $admin): array => [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'url' => route('messages.show', $admin),
                ])->all()
            : [];

        return Inertia::render('communications/inbox', [
            'conversations' => array_values($conversations),
            'administrators' => $administrators,
        ]);
    }

    public function showConversation(Request $request, User $participant): Response
    {
        $user = $request->user();
        $this->authorizeParticipant($user, $participant);

        $messages = $this->conversationQuery($user, $participant)
            ->with('sender:id,name')
            ->orderBy('created_at')
            ->limit(500)
            ->get()
            ->map(fn (DirectMessage $message): array => [
                'id' => $message->id,
                'body' => $message->body,
                'sent_at' => $message->created_at->toIso8601String(),
                'is_mine' => $message->sender_id === $user->id,
            ])
            ->all();

        return Inertia::render('communications/conversation', [
            'participant' => [
                'id' => $participant->id,
                'name' => $participant->name,
                'role' => $participant->role,
            ],
            'current_user_id' => $user->id,
            'messages' => $messages,
            'store_url' => route('messages.store', $participant),
        ]);
    }

    public function storeMessage(Request $request, User $participant): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeParticipant($user, $participant);
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        DirectMessage::query()->create([
            'sender_id' => $user->id,
            'recipient_id' => $participant->id,
            'body' => $validated['body'],
        ]);

        return to_route('messages.show', $participant);
    }

    private function authorizeParticipant(User $user, User $participant): void
    {
        $this->authorizeMessagingRole($user);
        abort_if($user->is($participant), 404);
        abort_unless(in_array($participant->role, ['admin', 'student'], true), 404);

        if ($user->role === 'student' && $participant->role !== 'admin') {
            abort_unless(
                $this->conversationQuery($user, $participant)->exists(),
                404,
            );
        }
    }

    private function authorizeMessagingRole(User $user): void
    {
        abort_unless(in_array($user->role, ['admin', 'student'], true), 403);
    }

    private function conversationQuery(User $user, User $participant): Builder
    {
        return DirectMessage::query()
            ->where(function (Builder $query) use ($user, $participant): void {
                $query->where('sender_id', $user->id)
                    ->where('recipient_id', $participant->id);
            })
            ->orWhere(function (Builder $query) use ($user, $participant): void {
                $query->where('sender_id', $participant->id)
                    ->where('recipient_id', $user->id);
            });
    }
}
