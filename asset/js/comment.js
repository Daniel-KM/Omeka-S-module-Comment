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

        // The tokens of an anonymous visitor are fetched first.
        if (form.attr('data-token-url') && !form.data('tokens-ready')) {
            Comment.prepareTokens(form).then(function() {
                if (form.data('tokens-ready')) {
                    Comment.validate(form);
                }
            });
            return;
        }

        var isAnonymous = $('#comment-main-container').data('is-anonymous');

        if (isAnonymous) {
            field = form.find('[name="o:email"]');
            var email = field.val().replace(/\s+/g, ' ').trim();
            if (Comment.validateEmail(email)) {
                field.css('color', 'auto');
            } else {
                field.css('color', 'red');
                error = true;
            }
        }

        field = form.find('[name="o:body"]');
        var text = field.val().replace(/\s+/g, ' ').trim();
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
        Comment.moveForm(event);
    },

    /**
     * Fetch the session tokens of an anonymous visitor and solve the pow.
     */
    prepareTokens: function(form) {
        if (form.data('tokens-promise')) {
            return form.data('tokens-promise');
        }
        const promise = fetch(form.attr('data-token-url'), {
            credentials: 'same-origin',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
        })
            .then(function(response) {
                return response.ok ? response.json() : Promise.reject();
            })
            .then(function(tokens) {
                form.find('input[name="csrf_' + form.attr('data-resource-id') + '"]').val(tokens.csrf);
                return tokens.pow_salt && window.CommentPow
                    ? window.CommentPow.solveForm(form[0], tokens.pow_salt)
                    : null;
            })
            .then(function() {
                form.data('tokens-ready', true);
            })
            .catch(function() {
                // Allow a new attempt.
                form.removeData('tokens-promise');
            });
        form.data('tokens-promise', promise);
        return promise;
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
    $(function() {

        $('.comment-reply').on('click', Comment.handleReply);
        $('.comment-edit').on('click', Comment.edit);
        $('.comment-delete').on('click', Comment.delete);
        $('.comment-flag').on('click', Comment.flag);
        $('.comment-unflag').on('click', Comment.unflag);
        $('.comment-subscribe:not(.comment-login)').on('click', Comment.subscribeResource);

        // Initialize identity mode toggle (account/alias/anonymous).
        Comment.initIdentityMode();

        $('.comment-form button').on('click', function(e) {
            e.preventDefault();
            Comment.validate($(this).closest('form'));
        });

        $('.comment-form').on('submit', function(e) {
            e.preventDefault();
            Comment.validate($(this));
        });

        $(document).on('focusin', '.comment-form[data-token-url]', function() {
            Comment.prepareTokens($(this));
        });

        document.addEventListener('o:jsend-success', function(event) {
            Comment.flagResponseHandler(event.detail);
        });

    });
})();

/**
 * Self-hosted proof-of-work for the comment form.
 *
 * The server issues a random salt with the tokens and sets the difficulty on
 * the form. The browser must find a decimal nonce such that sha256(salt + ':' +
 * nonce) starts with N leading hex zeros. The nonce is written to the hidden
 * pow_nonce input and validated server-side.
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

    // The input is added when the template does not render it.
    function solveForm(form, salt) {
        if (!window.crypto || !window.crypto.subtle) {
            return Promise.resolve();
        }
        const diff = parseInt(form.getAttribute('data-pow-difficulty') || '4', 10);
        let input = form.querySelector('input[name="pow_nonce"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'pow_nonce';
            form.appendChild(input);
        }
        return solve(salt, diff).then(function (nonce) {
            if (nonce !== null) {
                input.value = String(nonce);
            }
        });
    }

    window.CommentPow = {
        solveForm: solveForm,
    };
})();
