<?php

namespace Biin2013\LaravelApi\Tests\Unit;

use Biin2013\LaravelApi\Concerns\UseAdmin;
use Biin2013\LaravelApi\Tests\TestCase;

class UseAdminTraitTest extends TestCase
{
    public function test_matches_configured_username_exactly(): void
    {
        config(['api.admin.username' => 'admin']);

        $this->assertTrue((new AdminTraitStub('admin'))->isAdmin());
        $this->assertFalse((new AdminTraitStub('Admin'))->isAdmin());
        $this->assertFalse((new AdminTraitStub('administrator'))->isAdmin());
        $this->assertFalse((new AdminTraitStub('other'))->isAdmin());
        $this->assertFalse((new AdminTraitStub(null))->isAdmin());
        $this->assertFalse((new AdminTraitStub(''))->isAdmin());
    }

    public function test_trims_configured_username_before_comparing(): void
    {
        config(['api.admin.username' => '  admin  ']);

        $this->assertTrue((new AdminTraitStub('admin'))->isAdmin());
        $this->assertFalse((new AdminTraitStub(' admin'))->isAdmin());
    }

    public function test_returns_false_when_configured_username_is_empty_or_missing(): void
    {
        config(['api.admin.username' => '']);
        $this->assertFalse((new AdminTraitStub('admin'))->isAdmin());

        config(['api.admin.username' => '   ']);
        $this->assertFalse((new AdminTraitStub('admin'))->isAdmin());

        config(['api.admin.username' => null]);
        $this->assertFalse((new AdminTraitStub('admin'))->isAdmin());
    }

    public function test_returns_false_when_model_has_no_username_attribute(): void
    {
        config(['api.admin.username' => 'admin']);

        $this->assertFalse((new AdminTraitStub(null))->isAdmin());
    }
}

class AdminTraitStub
{
    use UseAdmin;

    public function __construct(public ?string $username)
    {
    }
}
