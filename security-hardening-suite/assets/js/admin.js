/**
 * Security Hardening Suite Admin JavaScript
 *
 * @package SHS
 * @since   1.0.0
 */

/* global shsData, jQuery */

(function ($) {
    'use strict';

    /**
     * Initialize all plugin functionality on DOM ready.
     *
     * @since 1.0.0
     */
    $(document).ready(function () {

        // ---- Toggle sub-settings visibility on checkbox change ----
        $('.shs-toggle input[type="checkbox"]').on('change', function () {
            var $subSettings = $(this).closest('td').find('.shs-sub-settings');
            if ($subSettings.length) {
                $subSettings.toggle($(this).is(':checked'));
            }
        });

        // ---- Trigger sub-settings visibility on page load ----
        $('.shs-toggle input[type="checkbox"]:checked').each(function () {
            var $subSettings = $(this).closest('td').find('.shs-sub-settings');
            if ($subSettings.length) {
                $subSettings.show();
            }
        });

        // ---- File Integrity Scan ----
        $('#shs-run-integrity-scan').on('click', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var $status = $('#shs-scan-status');
            var $results = $('#shs-scan-results');

            $btn.prop('disabled', true);
            $status.text(shsData.strings.scanning).css('color', '#666');

            $.ajax({
                url: shsData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'shs_file_integrity_scan',
                    _ajax_nonce: shsData.nonce
                },
                success: function (response) {
                    if (response.success) {
                        $status.text(shsData.strings.scanComplete).css('color', 'green');

                        var html = '<div class="notice notice-success"><p>' + response.data.message + '</p></div>';

                        if (response.data.total_changes > 0) {
                            html += '<h4>' + shsStrings('Changes Detected') + '</h4>';

                            if (response.data.changes.new && response.data.changes.new.length) {
                                html += '<p><strong>' + shsStrings('New Files') + ':</strong> ' + response.data.changes.new.length + '</p>';
                            }
                            if (response.data.changes.modified && response.data.changes.modified.length) {
                                html += '<p><strong>' + shsStrings('Modified Files') + ':</strong> ' + response.data.changes.modified.length + '</p>';
                            }
                            if (response.data.changes.deleted && response.data.changes.deleted.length) {
                                html += '<p><strong>' + shsStrings('Deleted Files') + ':</strong> ' + response.data.changes.deleted.length + '</p>';
                            }
                        } else {
                            html += '<p>' + shsStrings('No changes detected. All files match the baseline.') + '</p>';
                        }

                        $results.html(html).show();

                        // Reload the page after a short delay to refresh the entire view.
                        setTimeout(function () {
                            location.reload();
                        }, 2000);
                    } else {
                        $status.text(shsData.strings.scanError + ': ' + (response.data.message || shsStrings('Unknown error'))).css('color', 'red');
                        $btn.prop('disabled', false);
                    }
                },
                error: function () {
                    $status.text(shsData.strings.scanError).css('color', 'red');
                    $btn.prop('disabled', false);
                }
            });
        });

        // ---- Vulnerability Check ----
        $('#shs-run-vuln-check').on('click', function (e) {
            e.preventDefault();

            var $btn = $(this);
            var $status = $('#shs-vuln-status');
            var $results = $('#shs-vuln-results');

            $btn.prop('disabled', true);
            $status.text(shsData.strings.scanning).css('color', '#666');
            $results.hide();

            $.ajax({
                url: shsData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'shs_vulnerability_check',
                    _ajax_nonce: shsData.nonce
                },
                timeout: 120000, // 2 minutes for the full scan.
                success: function (response) {
                    if (response.success) {
                        var data = response.data;
                        var html = '';

                        var totalVulns = 0;
                        if (data.core && data.core.length) {
                            totalVulns += data.core.length;
                        }

                        $.each(data.plugins || {}, function (slug, plugin) {
                            totalVulns += (plugin.vulns || []).length;
                        });

                        $.each(data.themes || {}, function (slug, theme) {
                            totalVulns += (theme.vulns || []).length;
                        });

                        if (totalVulns === 0) {
                            html += '<div class="notice notice-success"><p>' + shsStrings('No known vulnerabilities detected.') + '</p></div>';
                        } else {
                            html += '<div class="notice notice-warning"><p><strong>' + totalVulns + ' ' + shsStrings('potential vulnerabilities found.') + '</strong></p></div>';
                        }

                        // Core vulnerabilities.
                        if (data.core && data.core.length) {
                            html += '<h4>' + shsStrings('WordPress Core') + '</h4>';
                            html += '<p>' + shsStrings('WordPress') + ' ' + (data.core_version || '') + '</p>';
                            $.each(data.core, function (i, vuln) {
                                html += '<p>- ' + (vuln.title || JSON.stringify(vuln)) + '</p>';
                            });
                        }

                        // Plugin vulnerabilities.
                        var pluginCount = 0;
                        $.each(data.plugins || {}, function (slug, plugin) {
                            if (plugin.vulns && plugin.vulns.length) {
                                pluginCount++;
                                if (pluginCount === 1) {
                                    html += '<h4>' + shsStrings('Plugin Vulnerabilities') + '</h4>';
                                }
                                html += '<p><strong>' + plugin.name + ' ' + plugin.version + '</strong></p>';
                                $.each(plugin.vulns, function (j, vuln) {
                                    html += '<p style="padding-left:16px;">- ' + (vuln.title || JSON.stringify(vuln)) + '</p>';
                                });
                            }
                        });

                        // Theme vulnerabilities.
                        var themeCount = 0;
                        $.each(data.themes || {}, function (slug, theme) {
                            if (theme.vulns && theme.vulns.length) {
                                themeCount++;
                                if (themeCount === 1) {
                                    html += '<h4>' + shsStrings('Theme Vulnerabilities') + '</h4>';
                                }
                                html += '<p><strong>' + theme.name + ' ' + theme.version + '</strong></p>';
                                $.each(theme.vulns, function (j, vuln) {
                                    html += '<p style="padding-left:16px;">- ' + (vuln.title || JSON.stringify(vuln)) + '</p>';
                                });
                            }
                        });

                        $results.html(html).show();
                        $status.text(shsData.strings.scanComplete).css('color', 'green');
                    } else {
                        $status.text(shsData.strings.scanError + ': ' + (response.data.message || shsStrings('Unknown error'))).css('color', 'red');
                    }
                },
                error: function (jqXHR, textStatus) {
                    $status.text(shsData.strings.scanError + ': ' + textStatus).css('color', 'red');
                },
                complete: function () {
                    $btn.prop('disabled', false);
                }
            });
        });

        // ---- Helper: Localized string fallback ----
        /**
         * Returns a string from the localized data or the raw key as fallback.
         *
         * @since 1.0.0
         * @param {string} key The string key.
         * @return {string} The translated string or original key.
         */
        function shsStrings(key) {
            if (shsData && shsData.strings && shsData.strings[key]) {
                return shsData.strings[key];
            }
            return key;
        }
    });

})(jQuery);
