<?php

use App\Enums\SopVersionStatus;
use App\Models\Department;
use App\Models\Sop;
use App\Models\SopVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirects guests from protected web pages to login', function () {
    foreach (['/dashboard', '/sops', '/sops/create', '/categories', '/departments', '/users', '/notifications', '/activity-logs', '/acknowledgements', '/my/pending-acknowledgements'] as $path) {
        $this->get($path)->assertRedirect(route('login'));
    }
});

it('renders the authentication pages', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Masuk');

    $this->get('/forgot-password')
        ->assertOk()
        ->assertSee('Lupa Password');

    $this->get('/reset-password/token-contoh?email=user@sisop.local')
        ->assertOk()
        ->assertSee('Reset Password');
});

it('logs in via the web form, redirects to the dashboard, and logs out', function () {
    $user = makeUser('qa', ['email' => 'qa.web@sisop.local', 'password' => 'password']);

    $this->post('/login', [
        'email' => 'QA.WEB@sisop.local',
        'password' => 'password',
    ])->assertRedirect(route('web.dashboard'));

    $this->assertAuthenticatedAs($user);

    $this->get('/dashboard')->assertOk()->assertSee('Dashboard');

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('rejects invalid credentials and inactive accounts on the web login form', function () {
    $active = makeUser('viewer', ['email' => 'active.web@sisop.local', 'password' => 'password']);
    $inactive = makeUser('viewer', ['email' => 'inactive.web@sisop.local', 'password' => 'password', 'is_active' => false]);

    $this->from('/login')->post('/login', [
        'email' => $active->email,
        'password' => 'salah-password',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();

    $this->from('/login')->post('/login', [
        'email' => $inactive->email,
        'password' => 'password',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('redirects authenticated users from login and root to the dashboard', function () {
    $user = makeUser('viewer');

    $this->actingAs($user)->get('/')->assertRedirect(route('web.dashboard'));
    $this->actingAs($user)->get('/login')->assertRedirect(route('web.dashboard'));
});

it('renders the dashboard and shows pending acknowledgements for viewers', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');

    ['sop' => $sop] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-DASH-001',
        'title' => 'SOP Dashboard',
        'requires_acknowledgement' => true,
    ]);

    $this->actingAs($viewer)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('SOP-DASH-001')
        ->assertSee('SOP Dashboard');
});

it('renders the SOP index and hides drafts from viewers', function () {
    $qa = makeUser('qa');
    $author = makeUser('author');
    $viewer = makeUser('viewer');

    ['sop' => $published] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-VISIBLE-001',
        'title' => 'SOP Terbit',
    ]);

    $draftSop = Sop::factory()->create([
        'sop_code' => 'SOP-DRAFT-001',
        'title' => 'SOP Draf Tersembunyi',
        'created_by' => $author->id,
        'department_id' => $published->department_id,
        'category_id' => $published->category_id,
    ]);
    SopVersion::factory()->create([
        'sop_id' => $draftSop->id,
        'approval_status' => SopVersionStatus::Draft,
        'created_by' => $author->id,
    ]);

    $this->actingAs($viewer)
        ->get('/sops')
        ->assertOk()
        ->assertSee('SOP-VISIBLE-001')
        ->assertDontSee('SOP-DRAFT-001');

    $this->actingAs($author)
        ->get('/sops')
        ->assertOk()
        ->assertSee('SOP-DRAFT-001');
});

it('renders the SOP detail page for authorized users and forbids drafts for viewers', function () {
    $qa = makeUser('qa');
    $viewer = makeUser('viewer');
    $author = makeUser('author');

    ['sop' => $sop, 'version' => $version] = makePublishedSop($qa, null, [
        'sop_code' => 'SOP-DETAIL-001',
        'title' => 'SOP Detail',
    ]);

    $draftSop = Sop::factory()->create([
        'created_by' => $author->id,
        'department_id' => $sop->department_id,
        'category_id' => $sop->category_id,
    ]);

    $this->actingAs($viewer)
        ->get(route('web.sops.show', $sop))
        ->assertOk()
        ->assertSee('SOP-DETAIL-001')
        ->assertSee('SOP Detail');

    $this->actingAs($viewer)
        ->get(route('web.sops.show', $draftSop))
        ->assertForbidden();

    $this->actingAs($author)
        ->get(route('web.sops.show', $draftSop))
        ->assertOk();
});

it('renders the create and edit SOP forms for permitted roles', function () {
    $qa = makeUser('qa');
    $author = makeUser('author');
    $viewer = makeUser('viewer');

    $sop = Sop::factory()->create([
        'created_by' => $author->id,
        'department_id' => Department::factory()->create()->id,
    ]);

    $this->actingAs($author)->get('/sops/create')->assertOk()->assertSee('Form SOP');
    $this->actingAs($author)->get(route('web.sops.edit', $sop))->assertOk();

    $this->actingAs($viewer)->get('/sops/create')->assertForbidden();
    $this->actingAs($viewer)->get(route('web.sops.edit', $sop))->assertForbidden();

    $other = Sop::factory()->create(['department_id' => $sop->department_id]);
    $this->actingAs($author)->get(route('web.sops.edit', $other))->assertOk();
});

it('renders management pages for permitted roles', function () {
    $qa = makeUser('qa', ['name' => 'QA Halaman']);
    $viewer = makeUser('viewer');
    $admin = makeUser('super-admin', ['name' => 'Admin Halaman']);

    $this->actingAs($viewer)->get('/categories')->assertOk();
    $this->actingAs($qa)->get('/categories')->assertOk();
    $this->actingAs($viewer)->get('/departments')->assertOk();
    $this->actingAs($viewer)->get('/notifications')->assertOk();
    $this->actingAs($viewer)->get('/my/pending-acknowledgements')->assertOk();

    $this->actingAs($qa)->get('/activity-logs')->assertOk();
    $this->actingAs($qa)->get('/acknowledgements')->assertOk();
    $this->actingAs($admin)->get('/users')->assertOk()->assertSee('QA Halaman');
    $this->actingAs($admin)->get('/activity-logs')->assertOk();
    $this->actingAs($admin)->get('/acknowledgements')->assertOk();
});

it('forbids restricted management pages for unauthorized roles', function () {
    $viewer = makeUser('viewer');
    $author = makeUser('author');
    $qa = makeUser('qa');

    $this->actingAs($viewer)->get('/users')->assertForbidden();
    $this->actingAs($qa)->get('/users')->assertForbidden();
    $this->actingAs($author)->get('/users')->assertForbidden();

    $this->actingAs($viewer)->get('/activity-logs')->assertForbidden();
    $this->actingAs($author)->get('/activity-logs')->assertForbidden();

    $this->actingAs($viewer)->get('/acknowledgements')->assertForbidden();
    $this->actingAs($author)->get('/acknowledgements')->assertForbidden();
});

it('redirects inactive users away from authenticated web pages', function () {
    $inactive = makeUser('viewer', ['is_active' => false]);

    $this->actingAs($inactive)
        ->get('/dashboard')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
