<?php declare(strict_types=1);

namespace CommentTest\Controller;

use Comment\Controller\AbstractCommentController;
use Comment\Spam\LocalSpamChecker;
use Omeka\Entity\User;
use PHPUnit\Framework\TestCase;

class RecentGuestTest extends TestCase
{
    private function controller(): AbstractCommentController
    {
        return new class(new LocalSpamChecker()) extends AbstractCommentController {
            public function proxyIsRecentGuest($user): bool
            {
                return $this->isRecentGuest($user);
            }
        };
    }

    private function user(string $role, string $created): User
    {
        $user = $this->createMock(User::class);
        $user->method('getRole')->willReturn($role);
        $user->method('getCreated')->willReturn(new \DateTime($created));
        return $user;
    }

    public function testRecentGuestIsStillChecked(): void
    {
        $controller = $this->controller();
        $this->assertTrue($controller->proxyIsRecentGuest($this->user('guest', '-1 hour')));
        $this->assertFalse($controller->proxyIsRecentGuest($this->user('guest', '-3 days')));
        $this->assertFalse($controller->proxyIsRecentGuest($this->user('editor', '-1 hour')));
        $this->assertFalse($controller->proxyIsRecentGuest(null));
    }
}
