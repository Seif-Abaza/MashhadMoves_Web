<?php

namespace Tests\Feature;

use Tests\TestCase;

class MovieApprovalPermissionTest extends TestCase
{
    public function test_video_module_exposes_can_approve_and_route_resolves_to_it(): void
    {
        $this->assertContains('can_approve', config('permissions.modules.video'));
        $this->assertSame('video', config('permissions.route_modules')['admin.video']);
        $this->assertSame('Movie Approval', __('label.movie_approval'));
    }

    public function test_assign_permissions_page_uses_movie_approval_label_for_video(): void
    {
        $blade = file_get_contents(resource_path('views/admin/role/add.blade.php'));
        $this->assertStringContainsString("label.movie_approval", $blade);
        $this->assertStringContainsString("\$moduleKey === 'video'", $blade);
    }
}
