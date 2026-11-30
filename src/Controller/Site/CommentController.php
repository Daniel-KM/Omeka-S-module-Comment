<?php declare(strict_types=1);

namespace Comment\Controller\Site;

use Comment\Controller\AbstractCommentController;
use Comment\Form\CommentForm;
use Laminas\View\Model\ViewModel;

class CommentController extends AbstractCommentController
{
    public function indexAction()
    {
        $params = $this->params()->fromRoute();
        $params['action'] = 'browse';
        return $this->forward()->dispatch('Comment\Controller\Site\Guest', $params);
    }

    /**
     * Issue the session tokens of the form of an anonymous visitor on use.
     */
    public function tokenAction()
    {
        $response = $this->getResponse();
        $response->getHeaders()
            ->addHeaderLine('Content-Type', 'application/json')
            ->addHeaderLine('Cache-Control', 'no-store')
            ->addHeaderLine('X-Robots-Tag', 'noindex, nofollow');

        try {
            $resource = $this->api()->read('resources', (int) $this->params()->fromQuery('resource_id'))->getContent();
        } catch (\Throwable $e) {
            return $response->setStatusCode(404)->setContent('{}');
        }

        $csrf = (new \Laminas\Form\Factory())->create(CommentForm::csrfElementSpec($resource->id()));

        // Checked on submit by the spam checker.
        $session = new \Laminas\Session\Container('Comment');
        $session->form_loaded_at = time();
        $powSalt = '';
        if (!$this->settings()->get('comment_pow_skip')) {
            $powSalt = bin2hex(random_bytes(16));
            $session->pow_salt = $powSalt;
            $session->pow_issued_at = time();
        }

        return $response->setContent(json_encode([
            'csrf' => $csrf->getValue(),
            'pow_salt' => $powSalt,
        ]));
    }

    public function browseAction()
    {
        $user = $this->identity();
        if (!$user) {
            return $this->redirectToLogin();
        }

        $this->browse()->setDefaults('comments');

        // Browse the comments of the user.

        // Do not limlit by site.
        // TODO When resource is not in site, set the right url.
        $site = $this->currentSite();

        $query = $this->params()->fromQuery();
        $query['owner_id'] = $user->getId();
        /*
        $query['site_id'] = $site->id();
        if ($this->siteSettings()->get('browse_attached_items', false)) {
            $query['site_attachments_only'] = true;
        }
         */

        $response = $this->api()->search('comments', $query);
        $this->paginator($response->getTotalResults());
        $comments = $response->getContent();

        $view = new ViewModel([
            'site' => $site,
            'user' => $user,
            'comments' => $comments,
            'resources' => $comments,
        ]);
        return $view
            ->setTemplate('guest/site/guest/comment-browse');
    }

    public function subscriptionAction()
    {
        $user = $this->identity();
        if (!$user) {
            return $this->redirectToLogin();
        }

        // Browse the subscription of the user.

        // Do not limlit by site.
        // TODO When resource is not in site, set the right url.
        $site = $this->currentSite();

        $this->browse()->setDefaults('comment_subscriptions');

        $query = $this->params()->fromQuery();
        $query['owner_id'] = $user->getId();
        /*
        $query['site_id'] = $site->id();
        if ($this->siteSettings()->get('browse_attached_items', false)) {
            $query['site_attachments_only'] = true;
        }
        */

        $response = $this->api()->search('comment_subscriptions', $query);
        $this->paginator($response->getTotalResults());
        $subscriptions = $response->getContent();

        $view = new ViewModel([
            'site' => $site,
            'user' => $user,
            'subscriptions' => $subscriptions,
            'resources' => $subscriptions,
        ]);
        return $view
            ->setTemplate('guest/site/guest/comment-subscription');
    }

    /**
     * Redirect to the login page of the module Guest, else to the main one.
     */
    protected function redirectToLogin()
    {
        $query = ['query' => ['redirect_url' => $this->getRequest()->getRequestUri()]];
        // Without the module Guest, its routes do not exist.
        return class_exists('Guest\Module', false)
            ? $this->redirect()->toRoute('site/guest/anonymous', ['site-slug' => $this->params('site-slug'), 'action' => 'login'], $query)
            : $this->redirect()->toRoute('login', [], $query);
    }
}
