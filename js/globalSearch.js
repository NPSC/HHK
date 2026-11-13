/* global $, getDialogWidth, flagAlertMessage, showInvoice */
/**
 * globalSearch.js
 *
 * The house header search box (#hhkGlobalSearch, added by SitePage::generateMenu()). Searches ws_search.php and shows
 * people, PSGs, reservations, visits, hospital stays, invoices and notes in groups; picking one goes to its page.
 *
 * Built on jQuery UI autocomplete so it fits the rest of the site today; the rendering is all in this widget, so it
 * can be moved to another component later without touching ws_search.php.
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
(function () {
    "use strict";

    // the box's data-search-url (SitePage::globalSearchMarkup): house ws_search.php, admin liveNameSearch.php
    var DEFAULT_SEARCH_URL = 'ws_search.php';

    // this file's ?v=build, reused for the scripts loaded on demand below
    var VERSION = (document.currentScript && document.currentScript.src.indexOf('?') > 0)
        ? document.currentScript.src.substring(document.currentScript.src.indexOf('?')) : '';

    function loadScript(url) {
        return $.ajax({url: url + VERSION, dataType: 'script', cache: true});
    }

    /**
     * A payment's receipt, shown the way every other page shows one: payments.js reprintReceipt() in the #pmtRcpt
     * dialog (Print, Email, Download). Pages that don't load payments.js or the print plugin get them on first use.
     */
    function openReceipt(idPayment) {
        var loads = [];

        if (typeof window.reprintReceipt !== 'function') {
            loads.push(loadScript('js/payments-min.js'));
        }
        if (typeof $.fn.printArea !== 'function') {
            loads.push(loadScript('../js/jquery.PrintArea.js'));
        }

        $.when.apply($, loads)
            .done(function () {
                var $rcpt = $('#pmtRcpt');

                if ($rcpt.length === 0) {
                    $rcpt = $('<div id="pmtRcpt" style="font-size: .9em; display: none;"></div>').appendTo('body');
                }
                // same set up as the pages that have it (e.g. AdditionalChargesReport.php)
                if (!$rcpt.dialog('instance')) {
                    $rcpt.dialog({
                        autoOpen: false,
                        resizable: true,
                        width: getDialogWidth(530),
                        modal: true,
                        title: 'Payment Receipt'
                    });
                }

                window.reprintReceipt(idPayment, '#pmtRcpt');
            })
            .fail(function () {
                flagAlertMessage('The receipt could not be loaded.', 'error');
            });
    }

    // the same silhouette ws_resc.php serves for a guest without a photo, drawn here instead of fetched
    var NO_PHOTO_SVG = '<svg xmlns="http://www.w3.org/2000/svg" fill="#8bbcdc" viewBox="0 0 16 16" aria-hidden="true">'
        + '<path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>';

    function defineWidget() {

        $.widget('hhk.globalSearch', $.ui.autocomplete, {

            options: {
                minLength: 2,
                delay: 150,
                position: {my: 'center top', at: 'center bottom', collision: 'flip fit'}
            },

            _create: function () {
                var self = this;
                this.tokens = [];
                this.xhr = null;

                this.options.source = function (request, response) {
                    self._fetch(request.term, response);
                };

                this._super();

                // group headers and messages are not selectable
                this.widget().menu('option', 'items', '> :not(.hhk-gs-group)');
                this.widget().addClass('hhk-gs-menu');

                // a widget built on autocomplete fires its events under its own prefix, lowercased by _trigger()
                // ('globalsearchselect'), not 'autocompleteselect'
                var prefix = this.widgetEventPrefix.toLowerCase(),
                    handlers = {};
                // keep what was typed in the box while arrowing through results
                handlers[prefix + 'focus'] = function (event) {
                    event.preventDefault();
                };
                handlers[prefix + 'select'] = function (event, ui) {
                    event.preventDefault();
                    self._go(ui.item);
                };
                this._on(handlers);
            },

            _fetch: function (term, response) {
                var self = this;

                if (this.xhr) {
                    this.xhr.abort();
                }

                this.xhr = $.getJSON(this.element.data('search-url') || DEFAULT_SEARCH_URL, {cmd: 'search', q: term})
                    .done(function (data) {
                        if (data && data.gotopage) {
                            window.location.assign(data.gotopage);
                            return;
                        }
                        if (!data || data.error) {
                            response([{type: 'msg', title: (data && data.error) ? data.error : 'Search failed.'}]);
                            return;
                        }

                        self.tokens = data.tokens || [];

                        var results = data.results || [];

                        // only the admin search's New Individual / New Organization rows: say so above them
                        if ($.grep(results, function (r) { return r.type !== 'new'; }).length === 0) {
                            results = [{type: 'msg', title: 'Nothing found'}].concat(results);
                        }

                        response(results);
                    })
                    .fail(function (jqxhr, status) {
                        if (status !== 'abort') {
                            response([{type: 'msg', title: 'Search failed.'}]);
                        }
                    });
            },

            _go: function (item) {
                if (item && item.receipt) {
                    openReceipt(item.receipt);
                    return;
                }
                if (!item || !item.url) {
                    return;
                }
                if (item.invoiceNumber) {
                    // pag.js (on every page with the menu): the same invoice dialog as every other invoice link
                    showInvoice(item.invoiceNumber, item.title, item.url);
                } else {
                    window.location.assign(item.url);
                }
            },

            _renderMenu: function (ul, items) {
                var self = this,
                    current = '';

                $.each(items, function (i, item) {

                    if (item.type === 'msg') {
                        $('<li>').addClass('hhk-gs-group hhk-gs-msg').text(item.title).appendTo(ul);
                        return;
                    }

                    if (item.type !== current) {
                        current = item.type;
                        var shown = $.grep(items, function (it) { return it.type === current; }).length;
                        var $hdr = $('<li>').addClass('hhk-gs-group').append($('<span>').text(item.typeLabel));
                        if (item.typeTotal > shown) {
                            $hdr.append($('<span>').addClass('hhk-gs-more').text(shown + ' of ' + item.typeTotal + ', keep typing to narrow'));
                        }
                        $hdr.appendTo(ul);
                    }

                    self._renderItemData(ul, item);
                });
            },

            // laid out like the name search's rows (createAutoComplete.js): photo, then the name and details on the
            // left, and the chips (room, member status, no return, invoice status, matched on) pushed to the right
            _renderItem: function (ul, item) {
                var $title = $('<div>').addClass('hhk-gs-title').append($('<span>').addClass('autocompleteName').text(item.title));

                // admin's create rows
                if (item.type === 'new') {
                    $title.prepend($('<i>').addClass('bi bi-plus-lg hhk-gs-new-icon').attr('aria-hidden', 'true'));
                }

                var $main = $('<div>').addClass('hhk-gs-main left').append($title);

                if (item.subtitle) {
                    $main.append($('<div>').addClass('hhk-gs-sub').text(item.subtitle));
                }
                if (item.snippet) {
                    $main.append(this._highlight($('<div>').addClass('hhk-gs-snippet'), item.snippet));
                }

                var $right = $('<div>').addClass('hhk-gs-right right');

                if (item.memberStatus) {
                    $right.append($('<span>').addClass('autocompleteMemStatus').text(item.memberStatus));
                }
                if (item.noReturn) {
                    $right.append($('<span>').addClass('autocompleteNoReturn').text(item.noReturn));
                }
                if (item.room) {
                    $right.append($('<span>').addClass('autocompleteRoom').text('Room ' + item.room));
                }
                // invoices: paid / partially paid / unpaid / carried
                if (item.pill) {
                    $right.append($('<span>').addClass('hhk-gs-pill hhk-gs-pill-' + item.pill.style).text(item.pill.label));
                }
                if (item.matchedOn) {
                    $right.append($('<span>').addClass('hhk-gs-match').text(item.matchedOn + ': ' + item.matchedValue));
                }

                var $row = $('<div>').addClass('hhk-gs-item');

                // people get their photo when the site shows guest photos (item.photo is '' when they have none)
                if (item.photo !== undefined) {
                    $row.append(item.photo
                        ? $('<img>').addClass('hhk-gs-photo').attr({src: item.photo, alt: '', loading: 'lazy'})
                        : $('<span>').addClass('hhk-gs-photo hhk-gs-nophoto').html(NO_PHOTO_SVG));
                }

                $row.append($main);

                if ($right.children().length > 0) {
                    $row.append($right);
                }

                return $('<li>').append($row).appendTo(ul);
            },


            // the searched words in bold, built from text nodes so nothing in the note is treated as markup
            _highlight: function ($el, text) {
                var words = $.map(this.tokens, function (t) {
                    return t.length > 1 ? t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') : null;
                });

                if (words.length === 0) {
                    return $el.text(text);
                }

                var rx = new RegExp('(' + words.join('|') + ')', 'ig');
                $.each(text.split(rx), function (i, part) {
                    if (i % 2 === 1) {
                        $el.append($('<b>').text(part));
                    } else if (part !== '') {
                        $el.append(document.createTextNode(part));
                    }
                });

                return $el;
            },

            _resizeMenu: function () {
                this.menu.element.outerWidth(Math.max(this.element.outerWidth(), Math.min(480, window.innerWidth - 16)));
            }
        });
    }

    // runs once the page's own scripts have loaded (this file is written into the body with the menu, which can be
    // ahead of a page's jQuery/jQuery UI includes); pages without jQuery UI just don't get the search
    function init() {
        if (typeof window.jQuery === 'undefined' || !window.jQuery.ui || !window.jQuery.ui.autocomplete) {
            return;
        }

        var $input = $('#hhkGlobalSearch');
        if ($input.length === 0) {
            return;
        }

        if (!$.hhk || !$.hhk.globalSearch) {
            defineWidget();
        }

        $input.globalSearch();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
