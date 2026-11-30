<?php declare(strict_types=1);

namespace Comment\View\Helper;

use Comment\Entity\Comment;
use Laminas\View\Helper\AbstractHelper;
use Omeka\Api\Representation\AbstractResourceEntityRepresentation;

class CommentForm extends AbstractHelper
{
    /**
     * The default partial view script.
     */
    const PARTIAL_NAME = 'common/comment-form';

    protected $formElementManager;

    public function __construct($formElementManager)
    {
        $this->formElementManager = $formElementManager;
    }

    /**
     * Return the partial to display the comment form.
     */
    public function __invoke(AbstractResourceEntityRepresentation $resource, array $options = []): string
    {
        $view = $this->getView();
        if (!$view->userIsAllowed(Comment::class, 'create')) {
            return '';
        }

        $plugins = $view->getHelperPluginManager();
        $fallbackSetting = $plugins->get('fallbackSetting');

        $user = $view->identity();
        $path = $options['path'] ?? $view->serverUrl(true);
        $siteSlug = $view->params()->fromRoute('site-slug');

        // For an anonymous visitor, the form is loaded on demand, because it
        // stores a csrf token and the anti-spam data in the session: so a
        // session is created only for the visitors who want to comment.
        if (empty($user) && $siteSlug && ($options['lazy'] ?? true)) {
            return $view->partial('common/comment-form-lazy', [
                'resource' => $resource,
                'url' => $view->url('site/comment', ['site-slug' => $siteSlug, 'action' => 'form'], ['query' => [
                    'resource_id' => $resource->id(),
                    'path' => $path,
                ]]),
            ]);
        }

        // Stamp the session when the form is rendered for an anonymous visitor:
        // the load time (too fast) and the proof-of-work salt are checked on
        // submit. Logged-in users are trusted and skip the spam check.
        $powSalt = '';
        if (empty($user)) {
            $session = new \Laminas\Session\Container('Comment');
            $session->form_loaded_at = time();
            if (!$plugins->get('setting')->__invoke('comment_pow_skip')) {
                $powSalt = bin2hex(random_bytes(16));
                $session->pow_salt = $powSalt;
                $session->pow_issued_at = time();
            }
        }

        // The options are passed on creation, so the form is initialized once,
        // with the csrf element named with the resource id.
        /** @var \Comment\Form\CommentForm $form */
        $form = $this->formElementManager->get(\Comment\Form\CommentForm::class, [
            'site_slug' => $siteSlug,
            'resource_id' => $resource->id(),
            'user' => $user,
            'path' => $path,
            'pow_salt' => $powSalt,
        ]);

        $label = $options['label'] ?? (string) $fallbackSetting('comment_label', ['site', 'global']);
        $structure = $options['structure'] ?? (string) $fallbackSetting('comment_structure', ['site', 'global'], 'flat');
        $closedOnLoad = $options['closed_on_load'] ?? (bool) $fallbackSetting('comment_closed_on_load', ['site', 'global'], false);
        $maxLength = $options['max_length'] ?? (int) $fallbackSetting('comment_max_length', ['site', 'global'], 2000);
        $skipGravatar = $options['skip_gravatar'] ?? (bool) $fallbackSetting('comment_skip_gravatar', ['site', 'global'], false);
        $legalText = $options['legal_text'] ?? (string) $fallbackSetting('comment_legal_text', ['site', 'global']);

        $template = $options['template'] ?? self::PARTIAL_NAME;

        $args = [
            'resource' => $resource,
            'commentForm' => $form,
            'label' => $label,
            'structure' => $structure,
            'closedOnLoad' => $closedOnLoad,
            'maxLength' => $maxLength,
            'skipGravatar' => $skipGravatar,
            'legalText' => $legalText,
            'template' => $template,
            'parentId' => null,
            'template'  => $template,
        ] + $options;
        unset($args['lazy']);

        return $view->partial($template, $args);
    }
}
