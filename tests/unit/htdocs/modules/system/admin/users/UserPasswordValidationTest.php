<?php

declare(strict_types=1);

namespace modulessystem\admin\users;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/modules/system/language/english/admin/users.php';
require_once XOOPS_ROOT_PATH . '/class/userutility.php';

function xoops_error(string $message): void
{
    echo $message;
}

/** Execute the shared checks before the controller sets any fields or calls insertUser(). */
class UserPasswordValidationTest extends TestCase
{
    private function validateForm(array $post, bool $isEdit): ?string
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/users/main.php');
        $start = strpos($source, '$uname = Request::getString(', strpos($source, "case 'users_save':"));
        self::assertNotFalse($start);
        $end = strpos($source, 'if ($isEdit) {', $start);
        self::assertNotFalse($end);
        self::assertLessThan(strpos($source, '$member_handler->insertUser($edituser)'), $end);
        self::assertLessThan(strpos($source, '$member_handler->insertUser($newuser)'), $end);
        $checks = substr($source, $start, $end - $start);

        $original = $_POST;
        $_POST = $post;
        $accepted = false;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; use Xmf\Request; use XoopsUserUtility; '
                . 'switch (1) { case 1: ' . $checks . ' $accepted = true; }');
            $message = ob_get_contents();
            self::assertSame($message === '', $accepted);

            return $accepted ? null : $message;
        } finally {
            ob_end_clean();
            $_POST = $original;
        }
    }

    private function validateNewUserPassword(string $pass1, string $pass2, string $uname): ?string
    {
        return $this->validateForm([
            'uname' => $uname, 'email' => 'member@example.invalid', 'password' => $pass1, 'pass2' => $pass2,
        ], false);
    }

    public static function formCases(): iterable
    {
        foreach (['add' => false, 'edit' => true] as $form => $edit) {
            yield "$form malformed email" => [$edit, ['email' => 'invalid-email'], 'The e-mail address is not valid'];
            yield "$form missing email" => [$edit, ['email' => ''], 'Email is required'];
            yield "$form missing user name" => [$edit, ['uname' => ''], 'User Name is required'];
            yield "$form missing confirmation" => [$edit, ['pass2' => ''], 'Retype Password is required'];
            yield "$form missing password" => [$edit, ['password' => ''], 'Password is required'];
        }
        yield 'edit without changing password' => [true, ['password' => '', 'pass2' => ''], null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formCases')]
    public function testRequiredFieldsBeforeSave(bool $edit, array $changes, ?string $expected): void
    {
        $value = bin2hex(random_bytes(8));
        $fields = $changes + [
            'uname' => 'member', 'email' => 'member@example.invalid', 'password' => $value, 'pass2' => $value,
        ];
        self::assertSame($expected, $this->validateForm($fields, $edit));
    }

    #[Test]
    public function emptyPass2RejectsNewUser(): void
    {
        $result = $this->validateNewUserPassword('secret123', '', 'testuser');
        $this->assertSame('Retype Password is required', $result,
            'Empty pass2 must be rejected for new user creation');
    }

    #[Test]
    public function bothPasswordsEmptyRejectsNewUser(): void
    {
        $result = $this->validateNewUserPassword('', '', 'testuser');
        $this->assertSame('Password is required', $result,
            'Both passwords empty must be rejected');
    }

    #[Test]
    public function mismatchedPasswordsRejectsNewUser(): void
    {
        $result = $this->validateNewUserPassword('abc123', 'xyz789', 'testuser');
        $this->assertSame(_AM_SYSTEM_USERS_STNPDNM, $result,
            'Mismatched passwords must be rejected');
    }

    #[Test]
    public function passwordEqualToUsernameRejectsNewUser(): void
    {
        $result = $this->validateNewUserPassword('TestUser', 'TestUser', 'testuser');
        $this->assertSame(_AM_SYSTEM_USERS_PWDEQUALSUNAME, $result,
            'Password equal to username (case-insensitive) must be rejected');
    }

    #[Test]
    public function validMatchingPasswordsAccepted(): void
    {
        $result = $this->validateNewUserPassword('Str0ng!Pass', 'Str0ng!Pass', 'admin');
        $this->assertNull($result, 'Valid matching passwords should be accepted');
    }

    #[Test]
    public function pass1EmptyWithPass2FilledRejects(): void
    {
        $result = $this->validateNewUserPassword('', 'somepassword', 'testuser');
        $this->assertSame('Password is required', $result,
            'Empty pass1 with filled pass2 must be rejected');
    }

    #[Test]
    public function sourceFileRequiresPass2ForNewUser(): void
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/users/main.php');
        $this->assertStringContainsString(
            "'' === \$pass2",
            $source,
            'New user creation must check for empty pass2'
        );
    }

    #[Test]
    public function sourceFileAlwaysHashesPasswordForNewUser(): void
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/users/main.php');
        // Verify that the new user path unconditionally hashes the password
        // (no longer gated by pass2 check for the setVar('pass', ...) call)
        $this->assertStringContainsString(
            "\$newuser->setVar('pass', password_hash(\$pass1, PASSWORD_DEFAULT))",
            $source,
            'New user password must always be hashed (not gated by pass2 check)'
        );
    }
}
