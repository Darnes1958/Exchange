<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\User;
use Tests\TestCase;

class UserScreenTitleTest extends TestCase
{
    public function test_the_screen_title_names_the_role_and_the_user(): void
    {
        $cashier = new User;
        $cashier->name = 'حمد علي';
        $cashier->role = UserRole::Cashier;

        $manager = new User;
        $manager->name = 'مدحت فهمي';
        $manager->role = UserRole::Admin;

        $general = new User;
        $general->name = 'سالم';
        $general->role = UserRole::SupperAdmin;

        $programmer = new User;
        $programmer->name = 'أحمد';
        $programmer->role = UserRole::Prog;

        $this->assertSame('شاشة الصراف : حمد علي', $cashier->screenTitle());
        $this->assertSame('شاشة المدير : مدحت فهمي', $manager->screenTitle());
        $this->assertSame('شاشة المدير العام : سالم', $general->screenTitle());
        $this->assertSame('شاشة المبرمج : أحمد', $programmer->screenTitle());
    }
}
