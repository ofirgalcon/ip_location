<?php $this->view('partials/head'); ?>

<div class="container">
    <div class="row">
        <div class="col-lg-12 ip-loc-admin-toolbar">
            <h3 class="ip-loc-admin-title">
                <i class="fa fa-map-marker"></i>
                <span data-i18n="ip_location.admin.title"></span>
            </h3>
            <button type="button" id="ip-loc-refresh" class="btn btn-default btn-xs"
                    data-toggle="tooltip" data-placement="bottom"
                    data-i18n="[title]ip_location.admin.refresh_tip">
                <i class="fa fa-refresh"></i>
                <span data-i18n="ip_location.admin.refresh"></span>
            </button>
            <button type="button" id="ip-loc-backfill" class="btn btn-primary btn-xs"
                    data-toggle="tooltip" data-placement="bottom"
                    data-i18n="[title]ip_location.admin.backfill_tip">
                <i class="fa fa-cloud-download"></i>
                <span data-i18n="ip_location.admin.backfill"></span>
            </button>
            <label class="ip-loc-limit-label"
                   data-toggle="tooltip" data-placement="bottom"
                   data-i18n="[title]ip_location.admin.limit_tip">
                <span data-i18n="ip_location.admin.limit"></span>
                <select id="ip-loc-limit" class="form-control input-sm">
                    <option value="5">5</option>
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </label>
            <label class="ip-loc-loop-label"
                   data-toggle="tooltip" data-placement="bottom"
                   data-i18n="[title]ip_location.admin.loop_tip">
                <input type="checkbox" id="ip-loc-loop" checked>
                <span data-i18n="ip_location.admin.loop"></span>
            </label>
            <i id="ip-loc-spinner" class="hide fa fa-cog fa-spin" aria-hidden="true"></i>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-12">
            <div id="ip-loc-backfill-progress" class="progress hide">
                <div class="progress-bar progress-bar-success progress-bar-striped active" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width: 0%;"></div>
                <div class="progress-bar-label"><span id="ip-loc-progress-percent"></span></div>
            </div>
            <br id="ip-loc-progress-space" class="hide">
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title" data-toggle="tooltip" data-placement="top"
                        data-i18n="ip_location.admin.service;[title]ip_location.admin.service_tip"></h3>
                </div>
                <div class="panel-body" style="padding:0;">
                    <table class="table table-striped table-condensed" id="ip-loc-service" style="margin:0;">
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title" data-toggle="tooltip" data-placement="top"
                        data-i18n="ip_location.admin.budget;[title]ip_location.admin.budget_tip"></h3>
                </div>
                <div class="panel-body" style="padding:0;">
                    <table class="table table-striped table-condensed" id="ip-loc-budget" style="margin:0;">
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title" data-toggle="tooltip" data-placement="top"
                        data-i18n="ip_location.admin.cache;[title]ip_location.admin.cache_tip"></h3>
                </div>
                <div class="panel-body" style="padding:0;">
                    <table class="table table-striped table-condensed" id="ip-loc-cache" style="margin:0;">
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title" data-toggle="tooltip" data-placement="top"
                        data-i18n="ip_location.admin.devices;[title]ip_location.admin.devices_tip"></h3>
                </div>
                <div class="panel-body" style="padding:0;">
                    <table class="table table-striped table-condensed" id="ip-loc-devices" style="margin:0;">
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title" data-toggle="tooltip" data-placement="top"
                        data-i18n="ip_location.admin.actions;[title]ip_location.admin.actions_tip"></h3>
                </div>
                <div class="panel-body">
                    <p class="help-block" data-i18n="ip_location.admin.actions_help"></p>
                    <button type="button" id="ip-loc-clear-backoff" class="btn btn-default btn-sm"
                            data-toggle="tooltip" data-placement="top"
                            data-i18n="[title]ip_location.admin.clear_backoff_tip">
                        <span data-i18n="ip_location.admin.clear_backoff"></span>
                    </button>
                    <button type="button" id="ip-loc-clear-negative" class="btn btn-default btn-sm"
                            data-toggle="tooltip" data-placement="top"
                            data-i18n="[title]ip_location.admin.clear_negative_tip">
                        <span data-i18n="ip_location.admin.clear_negative"></span>
                    </button>
                    <button type="button" id="ip-loc-clear-cache" class="btn btn-warning btn-sm"
                            data-toggle="tooltip" data-placement="top"
                            data-i18n="[title]ip_location.admin.clear_cache_tip">
                        <span data-i18n="ip_location.admin.clear_cache"></span>
                    </button>
                    <a class="btn btn-default btn-sm"
                       href="<?php echo conf('subdirectory'); ?>index.php?/show/listing/ip_location/ip_location"
                       data-toggle="tooltip" data-placement="top"
                       data-i18n="[title]ip_location.admin.open_listing_tip">
                        <span data-i18n="ip_location.admin.open_listing"></span>
                    </a>
                    <a class="btn btn-default btn-sm"
                       href="<?php echo conf('subdirectory'); ?>index.php?/show/report/ip_location/ip_location"
                       data-toggle="tooltip" data-placement="top"
                       data-i18n="[title]ip_location.admin.open_report_tip">
                        <span data-i18n="ip_location.admin.open_report"></span>
                    </a>
                </div>
            </div>
            <div id="ip-loc-result" class="alert hide" role="status"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="ip-loc-clear-cache-modal" tabindex="-1" role="dialog"
     aria-labelledby="ip-loc-clear-cache-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
                <h4 class="modal-title" id="ip-loc-clear-cache-modal-title"
                    data-i18n="ip_location.admin.clear_cache_modal_title"></h4>
            </div>
            <div class="modal-body">
                <p id="ip-loc-clear-cache-modal-filter" class="text-warning hide"></p>
                <p id="ip-loc-clear-cache-modal-body" class="text-danger"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"
                        data-i18n="dialog.cancel">Cancel</button>
                <button type="button" id="ip-loc-clear-cache-go" class="btn btn-danger"
                        data-i18n="ip_location.admin.clear_cache_modal_confirm">Wipe cache</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).on('appReady', function () {
    var running = false;
    var totals = { attempted: 0, resolved: 0, cache_hits: 0, api_resolved: 0, skipped: 0 };
    var lastStatus = null;
    // One AJAX per Batch size; allow large pending fleets (e.g. 2000 / 5).
    var maxLoopSteps = 5000;

    var row = function (label, valueHtml) {
        return '<tr><th style="width:45%">' + label + '</th><td>' + valueHtml + '</td></tr>';
    };

    var esc = function (s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    };

    var tipLabel = function (labelKey, tipKey) {
        return '<span class="ip-loc-tip" data-toggle="tooltip" data-placement="top" title="'
            + esc(i18n.t(tipKey)) + '">'
            + esc(i18n.t(labelKey)) + '</span>';
    };

    var initTips = function ($root) {
        ($root || $(document)).find('[data-toggle="tooltip"]').each(function () {
            var $el = $(this);
            if ($el.data('bs.tooltip')) {
                $el.tooltip('destroy');
            }
            // Honor data-placement (toolbar uses bottom so tips are not clipped under the navbar).
            $el.tooltip({
                placement: $el.attr('data-placement') || 'top',
                container: 'body'
            });
        });
    };

    var yesNo = function (on) {
        return on
            ? '<span class="label label-success">' + esc(i18n.t('yes')) + '</span>'
            : '<span class="label label-default">' + esc(i18n.t('no')) + '</span>';
    };

    var setBusy = function (on) {
        running = !!on;
        $('#ip-loc-backfill, #ip-loc-clear-backoff, #ip-loc-clear-negative, #ip-loc-clear-cache, #ip-loc-refresh')
            .prop('disabled', on);
        $('#ip-loc-spinner').toggleClass('hide', !on);
        if (!on && lastStatus) {
            $('#ip-loc-backfill').prop('disabled', !lastStatus.configured);
            $('#ip-loc-clear-backoff').prop('disabled', !lastStatus.backoff_active);
        }
    };

    var showResult = function (cls, msg) {
        $('#ip-loc-result')
            .removeClass('hide alert-success alert-warning alert-danger alert-info')
            .addClass('alert alert-' + cls)
            .text(msg);
    };

    var failMsg = function (xhr, fallbackKey) {
        var err = xhr && xhr.responseJSON && xhr.responseJSON.error;
        return err || i18n.t(fallbackKey || 'ip_location.admin.action_error');
    };

    var filterWarnConfirm = function (confirmKey) {
        var msg = i18n.t(confirmKey);
        if (lastStatus && lastStatus.session_filter_active) {
            msg = i18n.t('ip_location.admin.clear_cache_filter_warn') + '\n\n' + msg;
        }
        return window.confirm(msg);
    };

    var renderStatus = function (d) {
        if (!d || d.error) {
            showResult('danger', (d && d.error) ? d.error : i18n.t('ip_location.admin.load_error'));
            return;
        }
        lastStatus = d;

        var providerCell = d.provider_label
            ? esc(d.provider_label) + ' <code>' + esc(d.provider) + '</code>'
            : '<span class="label label-warning">' + esc(i18n.t('ip_location.admin.provider_unset')) + '</span>';

        $('#ip-loc-service tbody').html(
            row(tipLabel('ip_location.admin.provider', 'ip_location.admin.provider_tip'), providerCell)
            + row(tipLabel('ip_location.admin.configured', 'ip_location.admin.configured_tip'), yesNo(!!d.configured))
            + row(tipLabel('ip_location.admin.allow_client_geo', 'ip_location.admin.allow_client_geo_tip'), yesNo(!!d.allow_client_geo))
            + row(tipLabel('ip_location.admin.cache_ttl', 'ip_location.admin.cache_ttl_tip'),
                esc(d.cache_ttl_days) + ' ' + esc(i18n.t('ip_location.admin.days')))
            + row(tipLabel('ip_location.admin.device_ttl', 'ip_location.admin.device_ttl_tip'),
                esc(d.device_ttl_days) + ' ' + esc(i18n.t('ip_location.admin.days')))
            + row(tipLabel('ip_location.admin.serial_cap', 'ip_location.admin.serial_cap_tip'), esc(d.serial_resolve_cap))
        );

        var backoffCell = d.backoff_active
            ? '<span class="label label-warning">' + esc(i18n.t('ip_location.admin.backoff_yes')) + '</span> '
                + '<span class="ip-loc-tip" data-toggle="tooltip" data-placement="top" title="'
                + esc(moment.unix(d.backoff_until).format('llll')) + '">'
                + esc(moment.unix(d.backoff_until).fromNow()) + '</span>'
            : '<span class="label label-success">' + esc(i18n.t('ip_location.admin.backoff_no')) + '</span>';

        $('#ip-loc-budget tbody').html(
            row(tipLabel('ip_location.admin.budget_used', 'ip_location.admin.budget_used_tip'),
                esc(d.budget_used) + ' / ' + esc(d.daily_budget))
            + row(tipLabel('ip_location.admin.budget_left', 'ip_location.admin.budget_left_tip'), esc(d.budget_left))
            + row(tipLabel('ip_location.admin.backoff', 'ip_location.admin.backoff_tip'), backoffCell)
        );

        var hitRateVal = (d.lookup_hit_pct === null || d.lookup_hit_pct === undefined)
            ? '<span class="text-muted">—</span>'
            : esc(d.lookup_hit_pct) + '%';
        var hitsMissesVal = esc(d.lookup_hits_today) + ' / ' + esc(d.lookup_misses_today)
            + ' <span class="text-muted">(' + esc(d.lookup_total_today) + ')</span>';

        $('#ip-loc-cache tbody').html(
            row(tipLabel('ip_location.admin.cache_total', 'ip_location.admin.cache_total_tip'), esc(d.cache_total))
            + row(tipLabel('ip_location.admin.cache_ok', 'ip_location.admin.cache_ok_tip'), esc(d.cache_ok))
            + row(tipLabel('ip_location.admin.cache_ok_provider', 'ip_location.admin.cache_ok_provider_tip'),
                esc(d.cache_ok_current_provider))
            + row(tipLabel('ip_location.admin.cache_pending', 'ip_location.admin.cache_pending_tip'), esc(d.cache_pending))
            + row(tipLabel('ip_location.admin.cache_negative', 'ip_location.admin.cache_negative_tip'), esc(d.cache_negative))
            + row(tipLabel('ip_location.admin.cache_hit_rate', 'ip_location.admin.cache_hit_rate_tip'), hitRateVal)
            + row(tipLabel('ip_location.admin.cache_hits_misses', 'ip_location.admin.cache_hits_misses_tip'), hitsMissesVal)
        );

        $('#ip-loc-devices tbody').html(
            row(tipLabel('ip_location.admin.device_rows', 'ip_location.admin.device_rows_tip'), esc(d.device_rows))
            + row(tipLabel('ip_location.admin.device_ips', 'ip_location.admin.device_ips_tip'), esc(d.device_distinct_ips))
            + row(tipLabel('ip_location.admin.device_located', 'ip_location.admin.device_located_tip'),
                esc(d.device_with_location))
            + row(tipLabel('ip_location.admin.device_pending', 'ip_location.admin.device_pending_tip'),
                esc(d.device_geo_pending))
            + row(tipLabel('ip_location.admin.device_pending_ips', 'ip_location.admin.device_pending_ips_tip'),
                esc(d.device_geo_pending_ips))
        );

        initTips($('#ip-loc-service, #ip-loc-budget, #ip-loc-cache, #ip-loc-devices'));

        // Allow Update clients during backoff — server still applies warm cache; API pass stops itself.
        $('#ip-loc-backfill').prop('disabled', !d.configured || running);
        $('#ip-loc-clear-backoff').prop('disabled', !d.backoff_active || running);
    };

    var loadStatus = function () {
        return $.getJSON(appUrl + '/module/ip_location/get_admin_data')
            .done(renderStatus)
            .fail(function () {
                showResult('danger', i18n.t('ip_location.admin.load_error'));
            });
    };

    var runBackfillOnce = function (limit, afterIp) {
        return $.post(appUrl + '/module/ip_location/backfill_geo', {
            limit: limit,
            after_ip: afterIp || ''
        }, null, 'json');
    };

    var updateBackfillProgress = function (progressvalue, progressmax) {
        var processpercent = progressmax ? Math.round((progressvalue / progressmax) * 100) : 100;
        if (processpercent > 100) {
            processpercent = 100;
        }
        $('#ip-loc-backfill-progress .progress-bar')
            .css('width', processpercent + '%')
            .attr('aria-valuenow', processpercent)
            .attr('aria-valuemax', progressmax);
        $('#ip-loc-progress-percent').text(progressvalue + '/' + progressmax);
    };

    var showBackfillProgress = function (progressmax) {
        $('#ip-loc-backfill-progress').stop(true, true).removeClass('hide').show().css('opacity', 1);
        $('#ip-loc-progress-space').stop(true, true).removeClass('hide').show().css('opacity', 1);
        $('#ip-loc-backfill-progress .progress-bar')
            .css('width', '0%')
            .attr('aria-valuenow', 0)
            .attr('aria-valuemax', progressmax || 100);
        $('#ip-loc-progress-percent').text('0/' + (progressmax || 0));
    };

    var hideBackfillProgress = function () {
        $('#ip-loc-progress-space').fadeOut(1200, function () {
            $('#ip-loc-progress-space').addClass('hide');
            var el = document.getElementById('ip-loc-progress-space');
            if (el) {
                el.style.display = null;
                el.style.opacity = null;
            }
        });
        $('#ip-loc-backfill-progress').fadeOut(1200, function () {
            $('#ip-loc-backfill-progress').addClass('hide');
            var el = document.getElementById('ip-loc-backfill-progress');
            if (el) {
                el.style.display = null;
                el.style.opacity = null;
            }
            $('#ip-loc-backfill-progress .progress-bar').css('width', '0%').attr('aria-valuenow', 0);
            $('#ip-loc-progress-percent').text('');
        });
    };

    var runBackfill = function () {
        if (running) {
            return;
        }
        var limit = parseInt($('#ip-loc-limit').val(), 10) || 50;
        var afterIp = '';
        var steps = 0;
        var sameCursorRetries = 0;
        // Progress is in distinct WAN IPs (same units as backfill), not device rows.
        var progressMax = (lastStatus && lastStatus.device_geo_pending_ips)
            ? parseInt(lastStatus.device_geo_pending_ips, 10) || 0
            : 0;
        if (progressMax < 1 && lastStatus && lastStatus.device_distinct_ips) {
            progressMax = parseInt(lastStatus.device_distinct_ips, 10) || 0;
        }
        if (progressMax < 1) {
            progressMax = 1;
        }
        totals = { attempted: 0, resolved: 0, cache_hits: 0, api_resolved: 0, skipped: 0, examined: 0 };
        setBusy(true);
        showBackfillProgress(progressMax);
        showResult('info', i18n.t('ip_location.admin.backfill_running'));

        var finishOk = function (cls, msg) {
            setBusy(false);
            showResult(cls, msg);
            // Leave the final N/M visible briefly (Geekbench-style), then fade.
            setTimeout(hideBackfillProgress, 800);
            loadStatus();
        };

        var batchMsgVars = function (src) {
            return {
                attempted: src.attempted || 0,
                resolved: src.resolved || 0,
                cache_hits: src.cache_hits || 0,
                api_resolved: src.api_resolved || 0,
                skipped: src.skipped || 0,
                budget_left: src.budget_left
            };
        };

        var step = function () {
            var prevAfter = afterIp;
            runBackfillOnce(limit, afterIp).done(function (res) {
                if (!res || res.error) {
                    finishOk('danger', (res && res.error) ? res.error : i18n.t('ip_location.admin.backfill_error'));
                    return;
                }
                totals.attempted += res.attempted || 0;
                totals.resolved += res.resolved || 0;
                totals.cache_hits += res.cache_hits || 0;
                totals.api_resolved += res.api_resolved || 0;
                totals.skipped += res.skipped || 0;
                totals.examined += res.examined || ((res.resolved || 0) + (res.skipped || 0));
                steps += 1;

                // Cumulative pending IPs finished (same units as progressMax / pending keyset).
                var progressValue = totals.examined;
                if (progressValue > progressMax) {
                    progressMax = progressValue;
                }
                if (res.more && progressValue >= progressMax) {
                    progressMax = progressValue + Math.max(limit, 1);
                }
                if (!res.more && !res.work_remaining) {
                    // Truly finished — pin bar to completed work, do not invent a fake 100% of a stale estimate.
                    progressMax = Math.max(progressValue, 1);
                }
                updateBackfillProgress(progressValue, progressMax);

                // Accept empty string (rescan-from-start); do not keep a stale cursor.
                if (typeof res.after_ip === 'string') {
                    afterIp = res.after_ip;
                }

                var summary = i18n.t('ip_location.admin.backfill_batch', batchMsgVars(res));

                // Same cursor + more is normal for lock races — retry a few times, then stall.
                if (res.more && afterIp === prevAfter) {
                    sameCursorRetries += 1;
                    if (sameCursorRetries < 3 && $('#ip-loc-loop').is(':checked') && steps < maxLoopSteps) {
                        showResult('info', summary + ' — ' + i18n.t('ip_location.admin.backfill_continue'));
                        setTimeout(step, 600);
                        return;
                    }
                    finishOk('warning', i18n.t('ip_location.admin.backfill_stall'));
                    return;
                }
                sameCursorRetries = 0;

                // Re-read loop each step so unchecking mid-run stops further batches.
                var shouldContinue = $('#ip-loc-loop').is(':checked') && !!res.more && steps < maxLoopSteps;

                if (shouldContinue) {
                    showResult('info', summary + ' — ' + i18n.t('ip_location.admin.backfill_continue'));
                    setTimeout(step, 200);
                    return;
                }

                var totalsMsg = batchMsgVars(totals);

                // Budget/backoff left work on the table — never call that "Done".
                if (res.work_remaining && !res.more) {
                    if (res.stop_reason === 'budget_exhausted') {
                        finishOk('warning', i18n.t('ip_location.admin.backfill_budget', totalsMsg));
                        return;
                    }
                    if (res.stop_reason === 'backoff_active') {
                        finishOk('warning', i18n.t('ip_location.admin.backfill_backoff', totalsMsg));
                        return;
                    }
                    finishOk('warning', i18n.t('ip_location.admin.backfill_partial', totalsMsg));
                    return;
                }

                if (res.more) {
                    // Loop unchecked or step cap — work remains.
                    finishOk('warning', i18n.t('ip_location.admin.backfill_partial', totalsMsg));
                    return;
                }

                finishOk('success', i18n.t('ip_location.admin.backfill_done', totalsMsg));
            }).fail(function (xhr) {
                finishOk('danger', failMsg(xhr, 'ip_location.admin.backfill_error'));
            });
        };
        step();
    };

    $('#ip-loc-refresh').on('click', function () {
        loadStatus();
    });
    $('#ip-loc-backfill').on('click', runBackfill);

    $('#ip-loc-clear-backoff').on('click', function () {
        if (running) {
            return;
        }
        setBusy(true);
        $.post(appUrl + '/module/ip_location/clear_backoff', {}, null, 'json')
            .done(function (res) {
                setBusy(false);
                if (!res || !res.ok) {
                    showResult('danger', (res && res.error) ? res.error : i18n.t('ip_location.admin.action_error'));
                    return;
                }
                if (res.status) {
                    renderStatus(res.status);
                } else {
                    loadStatus();
                }
                showResult('success', i18n.t('ip_location.admin.clear_backoff_done'));
            })
            .fail(function (xhr) {
                setBusy(false);
                showResult('danger', failMsg(xhr));
            });
    });

    $('#ip-loc-clear-negative').on('click', function () {
        if (running) {
            return;
        }
        if (!filterWarnConfirm('ip_location.admin.clear_negative_confirm')) {
            return;
        }
        setBusy(true);
        $.post(appUrl + '/module/ip_location/clear_negative_cache', {}, null, 'json')
            .done(function (res) {
                setBusy(false);
                if (!res || !res.ok) {
                    showResult('danger', (res && res.error) ? res.error : i18n.t('ip_location.admin.action_error'));
                    return;
                }
                if (res.status) {
                    renderStatus(res.status);
                } else {
                    loadStatus();
                }
                showResult('success', i18n.t('ip_location.admin.clear_negative_done', {
                    deleted: res.deleted || 0
                }));
            })
            .fail(function (xhr) {
                setBusy(false);
                showResult('danger', failMsg(xhr));
            });
    });

    // Bootstrap modal — do not use window.confirm (some browsers / embeds auto-accept it).
    var runClearGeoCache = function () {
        setBusy(true);
        $.post(appUrl + '/module/ip_location/clear_geo_cache', {}, null, 'json')
            .done(function (res) {
                setBusy(false);
                if (!res || !res.ok) {
                    showResult('danger', (res && res.error) ? res.error : i18n.t('ip_location.admin.action_error'));
                    return;
                }
                if (res.status) {
                    renderStatus(res.status);
                } else {
                    loadStatus();
                }
                showResult('success', i18n.t('ip_location.admin.clear_cache_done', {
                    deleted: res.deleted || 0
                }));
            })
            .fail(function (xhr) {
                setBusy(false);
                showResult('danger', failMsg(xhr));
            });
    };

    $('#ip-loc-clear-cache').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (running) {
            return;
        }
        $(this).tooltip('hide');
        $('#ip-loc-clear-cache-modal-body').text(i18n.t('ip_location.admin.clear_cache_confirm'));
        if (lastStatus && lastStatus.session_filter_active) {
            $('#ip-loc-clear-cache-modal-filter')
                .text(i18n.t('ip_location.admin.clear_cache_filter_warn'))
                .removeClass('hide');
        } else {
            $('#ip-loc-clear-cache-modal-filter').text('').addClass('hide');
        }
        $('#ip-loc-clear-cache-modal').modal('show');
    });

    $('#ip-loc-clear-cache-go').on('click', function () {
        if (running) {
            return;
        }
        $('#ip-loc-clear-cache-modal').modal('hide');
        runClearGeoCache();
    });

    var $page = $('.ip-loc-admin-toolbar').closest('.container');
    initTips($page);
    loadStatus();
});
</script>
<style>
.ip-loc-admin-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 10px;
    margin-bottom: 12px;
}
.ip-loc-admin-title {
    display: inline-block;
    margin: 0 4px 0 0;
    font-size: 24px;
    line-height: 1.2;
}
.ip-loc-limit-label,
.ip-loc-loop-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    font-weight: normal;
    font-size: 13px;
    font-family: inherit;
    font-style: normal;
    line-height: 1.4;
    cursor: help;
}
.ip-loc-tip,
.panel-title[data-toggle="tooltip"] {
    cursor: help;
    border-bottom: 1px dotted transparent;
}
.ip-loc-tip:hover,
.panel-title[data-toggle="tooltip"]:hover {
    border-bottom-color: rgba(0, 0, 0, 0.35);
}
.ip-loc-limit-label select {
    display: inline-block;
    width: auto;
    height: 24px;
    padding: 2px 6px;
    font-size: 12px;
}
.ip-loc-loop-label input[type="checkbox"] {
    margin: 0;
    vertical-align: middle;
}
#ip-loc-service th,
#ip-loc-budget th,
#ip-loc-cache th,
#ip-loc-devices th {
    font-weight: 600;
}
</style>

<?php $this->view('partials/foot'); ?>
