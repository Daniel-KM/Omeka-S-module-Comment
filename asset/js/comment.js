'use strict';

/**
 * Requires common-dialog.js.
 *
 * @see Comment, ContactUs, Contribute, Generate, Guest, Resa, SearchHistory, Selection, TwoFactorAuth.
 */

var Comment = {
    _submitting: false,

    validate: function(form) {
        var button = form.find('button');
        var error = false;
        var field;

        // Prevent double submission.
        if (Comment._submitting || button.prop('disabled')) {
            return;
        }

        var isAnonymous = $('#comment-main-container').data('is-anonymous');

        if (isAnonymous) {
            field = form.find('[name="o:email"]');
            var email = $.trim(field.val().replace(/\s+/g, ' '));
            if (Comment.validateEmail(email)) {
                field.css('color', 'auto');
            } else {
                field.css('color', 'red');
                error = true;
            }
        }

        field = form.find('[name="o:body"]');
        var text = $.trim(field.val().replace(/\s+/g, ' '));
        if (text.length == 0) {
            field.val('');
            error = true;
        }

        if (error) {
            return;
        }

        if (isAnonymous) {
            var legalAgreement = form.find('[name="legal_agreement"]');
            if (legalAgreement.length > 0 && !legalAgreement.prop('checked')) {
                var msg = 'You should accept the legal agreement.';
                CommonDialog.dialogAlert({
                    heading: Omeka.jsTranslate('Comment'),
                    message: Omeka.jsTranslate(msg),
                });
                return;
            }
        }

        // Disable immediately to prevent double submission.
        Comment._submitting = true;
        button.prop('disabled', true);

        // Use CommonDialog.jSend for AJAX submission.
        CommonDialog.jSend({
            preventDefault: function() {},
            target: form[0],
            submitter: button[0],
        });
    },

    validateEmail: function(email) {
        var re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
        return re.test(email);
    },

    handleReply: function(event) {
        if ($('#comment-form').length) {
            Comment.moveForm(event);
            return;
        }
        Comment.loadForm().then(function() {
            Comment.moveForm(event);
        });
    },

    /**
     * Load the form of an anonymous visitor, that is not rendered with the
     * page, so no session is created for the visitors who only read it.
     */
    loadForm: function() {
        const lazy = $('.comment-form-lazy').first();
        if (!lazy.length) {
            return Promise.resolve();
        }
        lazy.find('.comment-form-load').prop('disabled', true);
        return fetch(lazy.data('url'), {
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
        })
            .then(function(response) {
                return response.ok ? response.text() : '';
            })
            .then(function(html) {
                if (html.trim() === '') {
                    lazy.find('.comment-form-load').prop('disabled', false);
                    return;
                }
                const form = $(html);
                lazy.replaceWith(form);
                Comment.bindForm(form, true);
            });
    },

    bindForm: function(root, withPow) {
        const scope = $(root);
        scope.find('.comment-form button').on('click', function(e) {
            e.preventDefault();
            Comment.validate($(this).closest('form'));
        });
        scope.find('.comment-form').on('submit', function(e) {
            e.preventDefault();
            Comment.validate($(this));
        });
        Comment.initIdentityMode();
        // On page load, the proof-of-work is started by its own script.
        if (withPow && window.CommentPow) {
            scope.find('form[data-pow-salt]').each(function() {
                window.CommentPow.setupForm(this);
            });
        }
    },

    finalizeMove: function() {
        $('#comment-form-body_parent').attr('style', '');
    },

    moveForm: function(event) {
        const button = event.currentTarget;
        const commentId = Comment.getCommentId(button);
        $('#comment-form').insertAfter(button);
        $('#comment_parent_id').val(commentId);
    },

    edit: function(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const commentId = Comment.getCommentId(button);
        const commentBody = $(button).closest('.comment').find('.comment-body').text().trim();
        CommonDialog.dialogPrompt({
            heading: Omeka.jsTranslate('Comment'),
            message: Omeka.jsTranslate('Edit your comment'),
            textarea: true,
            defaultValue: commentBody,
            nl2br: false,
        }).then(function(updatedText) {
            if (updatedText === null || updatedText === commentBody) {
                return;
            }
            button.dataset.action = Comment.getBasePath() + '/' + commentId  +'/edit';
            button.dataset.payload = JSON.stringify({ 'o:body': updatedText });
            event.target = button;
            CommonDialog.jSend(event);
        });
    },

    delete: function(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const commentId = Comment.getCommentId(button);
        CommonDialog.dialogConfirm({
            heading: Omeka.jsTranslate('Comment'),
            message: Omeka.jsTranslate('Are you sure you want to delete this comment?'),
        }).then(function(confirmed) {
            if (!confirmed) {
                return;
            }
            button.dataset.action = Comment.getBasePath() + '/' + commentId + '/delete';
            button.dataset.payload = JSON.stringify({});
            event.target = button;
            CommonDialog.jSend(event);
        });
    },

    flag: function(event) {
        const button = event.currentTarget;
        const commentId = Comment.getCommentId(button);
        button.dataset.action = Comment.getBasePath() + '/flag';
        button.dataset.payload = JSON.stringify({ id: commentId });
        event.target = button;
        CommonDialog.jSend(event);
    },

    unflag: function(event) {
        const button = event.currentTarget;
        const commentId = Comment.getCommentId(button);
        button.dataset.action = Comment.getBasePath() + '/unflag';
        button.dataset.payload = JSON.stringify({ id: commentId });
        event.target = button;
        CommonDialog.jSend(event);
    },

    subscribeResource: function(event) {
        const button = event.currentTarget;
        const action = button.dataset.subscriptionAction ? button.dataset.subscriptionAction : 'toggle';
        const resourceId = button.dataset.id ? button.dataset.id : 0;
        button.dataset.action = Comment.getBasePath() + '/subscribe-resource';
        button.dataset.payload = JSON.stringify({ action: action, id: resourceId });
        event.target = button;
        CommonDialog.jSend(event);
    },

    flagResponseHandler: function(response, status, jqxhr) {
        if (!response || !response.data || !response.data.status || !response.data.data || !response.data.data.status) {
            return;
        }
        if (response.data.data.status === 'commented') {
            var moderation = !!response.data.data.moderation;
            var msg = moderation
                ? Omeka.jsTranslate('Your comment was added. It will be displayed once approved.')
                : Omeka.jsTranslate('Your comment is online.');
            var commentId = response.data.data.comment && response.data.data.comment['o:id']
                ? response.data.data.comment['o:id'] : null;
            var anchor = commentId ? '#comment-' + commentId : '#block-comments';
            var goToComment = function () {
                // Force a real reload (assign to same path only updates the
                // hash without re-rendering). Setting the hash first ensures
                // the browser scrolls to the new comment after reload.
                window.location.hash = anchor;
                location.reload();
            };
            if (typeof CommonDialog !== 'undefined' && CommonDialog.dialogAlert) {
                CommonDialog.dialogAlert({
                    heading: Omeka.jsTranslate('Comment'),
                    message: msg,
                    textOk: Omeka.jsTranslate('OK'),
                    textCancel: null,
                }).then(goToComment, goToComment);
            } else {
                goToComment();
            }
        } else if (response.data.data.status === 'deleted') {
            var commentId = response.data.data.comment['o:id'];
            // Remove from DOM: the comment div and its parent li if on browse page.
            var $comment = $('#comment-' + commentId);
            var $li = $comment.closest('li.resource');
            if ($li.length) {
                $li.remove();
            } else {
                $comment.remove();
            }
        } else if (response.data.data.status === 'flagged') {
            const comment = $('#comment-' + response.data.data.comment['o:id']);
            comment.find('.comment-body').first().addClass('comment-flagged');
            comment.find('.comment-flag').first().hide();
            comment.find('.comment-unflag').first().show();
        } else if (response.data.data.status == 'unflagged') {
            const comment = $('#comment-' + response.data.data.comment['o:id']);
            comment.find('.comment-body').first().removeClass('comment-flagged');
            comment.find('.comment-flag').first().show();
            comment.find('.comment-unflag').first().hide();
        } else if (response.data.data.status === 'subscribed') {
            const resourceId = response.data.data.comment_subscription['o:resource']['o:id'];
            $('.comment-subscribe[data-id="' + resourceId + '"]:not(.comment-login)').each(function() {
                $(this)
                    .removeClass('unsubscribed')
                    .addClass('subscribed');
                this.setAttribute('title', this.dataset.titleSubscribed);
                const textSpan = $(this).find('.comment-subscription-text');
                if (textSpan.length) {
                    textSpan.text(this.dataset.textSubscribed || this.dataset.titleSubscribed);
                }
            });
        } else if (response.data.data.status === 'unsubscribed') {
            const resourceId = response.data.data.comment_subscription['o:resource']['o:id'];
            $('.comment-subscribe[data-id="' + resourceId + '"]:not(.comment-login)').each(function() {
                  $(this)
                      .removeClass('subscribed')
                      .addClass('unsubscribed');
                  this.setAttribute('title', this.dataset.titleUnsubscribed);
                  const textSpan = $(this).find('.comment-subscription-text');
                  if (textSpan.length) {
                      textSpan.text(this.dataset.textUnsubscribed || this.dataset.titleUnsubscribed);
                  }
              });
              // Remove the resource from the list if on subscriptions page.
              $('.subscription-removable[data-id="' + resourceId + '"]').remove();
          }
    },

    getCommentId: function(el) {
        const id = $(el).parents('.comment').first().attr('data-id');
        return id ? id : $(el).parents('.comment').first().attr('id').substring(8);
    },

    getBasePath: function() {
        // Warning, the url may be any page and may be a clean url.
        // Default in public side is "/s/my-site/comment".
        return $('[data-comment-url]').data('comment-url');
    },

    /**
     * Initialize identity mode toggle for logged-in users.
     * Handles account, alias, and anonymous modes.
     */
    initIdentityMode: function() {
        var $identityMode = $('input[name="comment_identity_mode"]');
        if ($identityMode.length === 0) {
            return;
        }

        var $aliasFields = $('.comment-alias-field').closest('.field, .input');
        // If no .field wrapper, try parent elements.
        if ($aliasFields.length === 0) {
            $aliasFields = $('.comment-alias-field').parent();
        }

        // Function to toggle alias fields visibility.
        function toggleIdentityFields() {
            var mode = $('input[name="comment_identity_mode"]:checked').val()
                || $('input[name="comment_identity_mode"][type="hidden"]').val();
            if (mode === 'alias') {
                $aliasFields.show();
                // Make email required when using alias.
                $('#comment-alias-email').attr('required', true);
            } else {
                // Hide for both 'account' and 'anonymous' modes.
                $aliasFields.hide();
                $('#comment-alias-email').attr('required', false);
                // Clear values when switching away from alias mode.
                $('#comment-alias-name').val('');
                $('#comment-alias-email').val('');
            }
        }

        // Initial state.
        toggleIdentityFields();

        // Listen for changes.
        $identityMode.on('change', toggleIdentityFields);
    }
};

(function() {
    $(document).ready(function() {

        $('.comment-reply').click(Comment.handleReply);
        $('.comment-edit').click(Comment.edit);
        $('.comment-delete').click(Comment.delete);
        $('.comment-flag').click(Comment.flag);
        $('.comment-unflag').click(Comment.unflag);
        $('.comment-subscribe:not(.comment-login').click(Comment.subscribeResource);

        // Initialize the form and the identity mode toggle (account, alias,
        // anonymous).
        Comment.bindForm(document, false);

        $(document).on('click', '.comment-form-load', function(e) {
            e.preventDefault();
            Comment.loadForm();
        });

        document.addEventListener('o:jsend-success', function(event) {
            Comment.flagResponseHandler(event.detail);
        });

    });
})();

/**
 * Self-hosted proof-of-work for the comment form.
 *
 * The server embeds a random salt and a difficulty on every form tagged with
 * data-pow-salt. The browser must find a decimal nonce such that sha256(salt +
 * ':' + nonce) starts with N leading hex zeros. The nonce is written to the
 * hidden pow_nonce input and validated server-side.
 *
 * Runs via crypto.subtle (requires HTTPS or localhost).
 */
(function () {
    async function sha256Hex(message) {
        const buf = new TextEncoder().encode(message);
        const hash = await crypto.subtle.digest('SHA-256', buf);
        const bytes = new Uint8Array(hash);
        let hex = '';
        for (let i = 0; i < bytes.length; i++) {
            hex += bytes[i].toString(16).padStart(2, '0');
        }
        return hex;
    }

    async function solve(salt, difficulty) {
        const prefix = '0'.repeat(difficulty);
        for (let n = 0; n < 1e7; n++) {
            const h = await sha256Hex(salt + ':' + n);
            if (h.startsWith(prefix)) return n;
            // Yield to the UI every 256 iterations so the tab stays responsive
            // on low-end hardware.
            if ((n & 0xff) === 0) {
                await new Promise(function (r) { setTimeout(r, 0); });
            }
        }
        return null;
    }

    function setupForm(form) {
        const salt = form.getAttribute('data-pow-salt');
        const diff = parseInt(form.getAttribute('data-pow-difficulty') || '4', 10);
        const input = form.querySelector('input[name="pow_nonce"]');
        if (!salt || !input) return;
        const submits = form.querySelectorAll('[type="submit"]');
        for (const b of submits) { b.disabled = true; }
        solve(salt, diff).then(function (nonce) {
            if (nonce !== null) {
                input.value = String(nonce);
            }
            for (const b of submits) { b.disabled = false; }
        }).catch(function () {
            for (const b of submits) { b.disabled = false; }
        });
    }

    function init() {
        if (!window.crypto || !window.crypto.subtle) return;
        const forms = document.querySelectorAll('form[data-pow-salt]');
        forms.forEach(setupForm);
    }

    // Used for the forms loaded on demand.
    window.CommentPow = {
        setupForm: function (form) {
            if (window.crypto && window.crypto.subtle) {
                setupForm(form);
            }
        },
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
