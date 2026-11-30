<?php declare(strict_types=1);

namespace Comment\Controller\Site;

use Comment\Controller\AbstractCommentController;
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
     * Render the comment form for an anonymous visitor, loaded on demand.
     *
     * The form stores a csrf token and the anti-spam data in the session, so
     * it is not rendered with the resource page.
     */
    public function formAction()
    {
        $response = $this->getResponse();
        $response->getHeaders()
            ->addHeaderLine('Content-Type', 'text/html; charset=utf-8')
            ->addHeaderLine('Cache-Control', 'no-store')
            ->addHeaderLine('X-Robots-Tag', 'noindex, nofollow');

        try {
            $resource = $this->api()->read('resources', (int) $this->params()->fromQuery('resource_id'))->getContent();
        } catch (\Throwable $e) {
            return $response;
        }

        // The path is the url of the page of the resource, used to come back.
        $path = (string) $this->params()->fromQuery('path');
        $uri = $this->getRequest()->getUri();
        $base = $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() ? ':' . $uri->getPort() : '') . '/';
        if (strpos($path, $base) !== 0) {
            $path = null;
        }

        $viewHelpers = $this->getEvent()->getApplication()->getServiceManager()->get('ViewHelperManager');
        $response->setContent($viewHelpers->get('commentForm')($resource, [
            'lazy' => false,
            'path' => $path,
        ]));
        return $response;
    }

    public function browseAction()
    {
        $user = $this->identity();
        if (!$user) {
            return $this->redirect()->toRoute('site/guest/anonymous', ['site-slug' => $this->params('site-slug'), 'action' => 'login'], ['query' => ['redirect' => $this->getRequest()->getRequestUri()]]);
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
            return $this->redirect()->toRoute('site/guest/anonymous', ['site-slug' => $this->params('site-slug'), 'action' => 'login'], ['query' => ['redirect' => $this->getRequest()->getRequestUri()]]);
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
}
