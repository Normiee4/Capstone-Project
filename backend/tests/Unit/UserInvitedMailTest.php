<?php

namespace Tests\Unit;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use Tests\TestCase;

class UserInvitedMailTest extends TestCase
{
    private const URL = 'https://app.example/accept-invite?token=abc&email=jessa%40example.com';

    private function invitee(): User
    {
        $user = new User(['name' => 'Jessa Cruz', 'email' => 'jessa@example.com']);
        $user->setRelation('role', new Role(['role_name' => 'dept_head']));
        $user->setRelation('department', new Department(['department_name' => 'Accounting']));

        return $user;
    }

    public function test_invitation_email_is_branded_ifixz_and_carries_the_link(): void
    {
        $mail = (new UserInvited(self::URL))->toMail($this->invitee());
        $html = (string) $mail->render();

        $this->assertSame('You have been invited to the iFixz workspace', $mail->subject);
        $this->assertStringContainsString('Hello Jessa Cruz,', $html);
        $this->assertStringContainsString('Accounting', $html);
        $this->assertStringContainsString('Department Head', $html);
        $this->assertStringContainsString('href="'.e(self::URL).'"', $html);
        $this->assertStringNotContainsString('Zentra', $html);
    }

    public function test_plain_text_part_keeps_the_link_unescaped(): void
    {
        $mail = (new UserInvited(self::URL))->toMail($this->invitee());
        $text = view($mail->view[1], $mail->viewData)->render();

        $this->assertStringContainsString(self::URL, $text);
    }

    public function test_configured_logo_replaces_the_wordmark(): void
    {
        config(['mail.logo_url' => 'https://cdn.example/ifixz.png']);

        $html = (string) (new UserInvited(self::URL))->toMail($this->invitee())->render();

        $this->assertStringContainsString('src="https://cdn.example/ifixz.png"', $html);
    }
}
