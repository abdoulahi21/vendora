<?php

namespace Tests\Feature;

use App\Mail\StoreInvitationMail;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreInvitationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_can_invite_a_member_and_the_invitation_can_be_accepted(): void
    {
        Mail::fake();

        $manager = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'new.member@example.com']);
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($manager, ['role' => Store::ROLE_MANAGER]);

        $this->actingAs($manager)->post(route('stores.invitations.store', $store), [
            'email' => 'NEW.MEMBER@example.com',
            'role' => Store::ROLE_STAFF,
        ])->assertRedirect(route('stores.team.index', $store));

        Mail::assertSent(StoreInvitationMail::class);
        $invitation = StoreInvitation::query()->firstOrFail();
        $mailable = Mail::sent(StoreInvitationMail::class)->first();
        $this->assertNotNull($mailable);
        $token = basename((string) parse_url($mailable->acceptUrl, PHP_URL_PATH));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertSame('new.member@example.com', $invitation->email);

        $this->actingAs($manager)
            ->get(route('stores.team.index', $store))
            ->assertOk();

        $this->actingAs($invitee)
            ->post(route('store-invitations.accept', $token))
            ->assertRedirect(route('stores.show', $store));

        $this->assertDatabaseHas('store_user', [
            'store_id' => $store->id,
            'user_id' => $invitee->id,
            'role' => Store::ROLE_STAFF,
        ]);
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_invitation_links_cannot_be_used_by_another_email_address(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($owner, ['role' => Store::ROLE_OWNER]);
        $token = Str::random(64);
        $invitation = $store->invitations()->create([
            'invited_by' => $owner->id,
            'email' => 'recipient@example.com',
            'role' => Store::ROLE_STAFF,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($otherUser)
            ->get(route('store-invitations.show', $token))
            ->assertForbidden();

        $this->assertNull($invitation->fresh()->accepted_at);
        $this->assertDatabaseMissing('store_user', [
            'store_id' => $store->id,
            'user_id' => $otherUser->id,
        ]);
    }

    public function test_expired_invitation_links_are_not_accepted(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'recipient@example.com']);
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $token = Str::random(64);
        $store->invitations()->create([
            'invited_by' => $owner->id,
            'email' => $invitee->email,
            'role' => Store::ROLE_STAFF,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($invitee)
            ->get(route('store-invitations.show', $token))
            ->assertNotFound();
    }

    public function test_staff_members_cannot_invite_other_members(): void
    {
        $staff = User::factory()->create();
        $store = Store::create(['name' => 'Boutique', 'slug' => 'boutique']);
        $store->users()->attach($staff, ['role' => Store::ROLE_STAFF]);

        $this->actingAs($staff)
            ->post(route('stores.invitations.store', $store), [
                'email' => 'new.member@example.com',
                'role' => Store::ROLE_STAFF,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('store_invitations', 0);
    }
}
