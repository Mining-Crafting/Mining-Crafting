<script>
    window.pterodactylSSO = window.pterodactylSSO || {};
    if (!window.pterodactylSSO.copy) {
        window.pterodactylSSO.copy = function (value) {
            if (!value) {
                return;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).catch(function () {
                    window.pterodactylSSO.fallbackCopy && window.pterodactylSSO.fallbackCopy(value);
                });
                return;
            }
            window.pterodactylSSO.fallbackCopy && window.pterodactylSSO.fallbackCopy(value);
        };
    }
    if (!window.pterodactylSSO.fallbackCopy) {
        window.pterodactylSSO.fallbackCopy = function (value) {
            const area = document.createElement('textarea');
            area.value = value;
            area.style.position = 'fixed';
            area.style.top = '-1000px';
            document.body.appendChild(area);
            area.focus();
            area.select();
            try {
                document.execCommand('copy');
            } catch (err) {
                console.error('Copy failed', err);
            }
            document.body.removeChild(area);
        };
    }

    (function () {
        const root = document.getElementById('pterodactyl-overview');
        if (!root) {
            return;
        }

        const endpoint = root.dataset.refreshEndpoint;
        const powerEndpoint = root.dataset.powerEndpoint || null;
        const intervalSeconds = Math.max(5, parseInt(root.dataset.refreshInterval || '30', 10));

        const statusBadge = root.querySelector('[data-status-badge]');
        const statusLabel = statusBadge ? statusBadge.querySelector('[data-status-label]') : null;
        const uptimeEl = root.querySelector('[data-uptime]');
        const cpuUsedEl = root.querySelector('[data-cpu-used]');
        const cpuLimitEl = root.querySelector('[data-cpu-limit]');
        const memoryCard = root.querySelector('[data-metric-card="memory"]');
        const memoryUsedEl = root.querySelector('[data-memory-used]');
        const memoryLimitEl = root.querySelector('[data-memory-limit]');
        const diskCard = root.querySelector('[data-metric-card="disk"]');
        const diskUsedEl = root.querySelector('[data-disk-used]');
        const diskLimitEl = root.querySelector('[data-disk-limit]');
        const networkOutEl = root.querySelector('[data-network-out]');
        const networkInEl = root.querySelector('[data-network-in]');
        const powerButtons = Array.from(root.querySelectorAll('[data-power-signal]'));
        const copyButtons = Array.from(root.querySelectorAll('[data-copy-target]'));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const STATUS_CLASSES = (function () {
            if (!statusBadge) {
                return {};
            }
            try {
                return JSON.parse(statusBadge.dataset.statusClasses || '{}');
            } catch (error) {
                return {};
            }
        })();
        const STATUS_BASE = statusBadge ? (statusBadge.dataset.statusBaseClass || statusBadge.className) : '';

        if (!endpoint) {
            return;
        }

        let timerId = null;
        let isFetching = false;
        attachPowerHandlers();
        attachCopyHandlers();

        function startPolling() {
            fetchMetrics();
            timerId = setInterval(fetchMetrics, intervalSeconds * 1000);
            document.addEventListener('visibilitychange', handleVisibilityChange);
        }

        function stopPolling() {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
            document.removeEventListener('visibilitychange', handleVisibilityChange);
        }

        function handleVisibilityChange() {
            if (document.visibilityState === 'hidden') {
                if (timerId) {
                    clearInterval(timerId);
                    timerId = null;
                }
            } else if (!timerId) {
                fetchMetrics();
                timerId = setInterval(fetchMetrics, intervalSeconds * 1000);
            }
        }

        function fetchMetrics() {
            if (isFetching) {
                return;
            }
            isFetching = true;

            fetch(endpoint, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                cache: 'no-store',
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw response;
                    }
                    return response.json();
                })
                .then(applyMetrics)
                .catch(function (error) {
                    if (error && typeof error.json === 'function') {
                        error.json().then(function (payload) {
                            console.warn('Failed to refresh metrics:', payload?.message || error.statusText || error);
                        }).catch(function () {
                            console.warn('Failed to refresh metrics:', error);
                        });
                    } else {
                        console.warn('Failed to refresh metrics:', error);
                    }
                })
                .finally(function () {
                    isFetching = false;
                });
        }

        function applyMetrics(payload) {
            if (!payload || typeof payload !== 'object') {
                return;
            }

            if (payload.status) {
                updateStatusBadge(payload.status);
            }

            if (payload.usage) {
                updateUsage(payload.usage);
            }

            if (payload.network) {
                if (networkOutEl && payload.network.tx_label !== undefined) {
                    networkOutEl.textContent = payload.network.tx_label;
                }
                if (networkInEl && payload.network.rx_label !== undefined) {
                    networkInEl.textContent = payload.network.rx_label;
                }
            }

            if (payload.uptime && uptimeEl) {
                const label = payload.uptime.label ?? formatDuration(payload.uptime.seconds ?? 0);
                uptimeEl.textContent = label;
            }
        }

        function updateStatusBadge(meta) {
            if (!statusBadge) {
                return;
            }
            const state = (meta.state || '').toLowerCase();
            const badgeClass = meta.classes || STATUS_CLASSES[state] || STATUS_CLASSES.default || '';
            statusBadge.className = STATUS_BASE + (badgeClass ? ' ' + badgeClass : '');
            if (statusLabel) {
                statusLabel.textContent = meta.label || formatStatusLabel(state);
            }
        }

        function updateUsage(usage) {
            if (cpuUsedEl && usage.cpu) {
                const percent = typeof usage.cpu.percent === 'number' ? number_format(usage.cpu.percent, 2) + '%' : '—';
                cpuUsedEl.textContent = percent;
                if (cpuLimitEl) {
                    cpuLimitEl.textContent = usage.cpu.limit_label || 'Unlimited';
                }
            }

            if (memoryUsedEl && usage.memory) {
                const usedBytes = typeof usage.memory.used_bytes === 'number' ? usage.memory.used_bytes : null;
                const limitLabel = usage.memory.limit_label || 'Unlimited';
                memoryUsedEl.textContent = usedBytes !== null ? formatGiB(usedBytes) : '—';
                if (memoryLimitEl) {
                    memoryLimitEl.textContent = limitLabel;
                }
            }

            if (diskUsedEl && usage.disk) {
                const usedBytes = typeof usage.disk.used_bytes === 'number' ? usage.disk.used_bytes : null;
                const limitLabel = usage.disk.limit_label || 'Unlimited';
                diskUsedEl.textContent = usedBytes !== null ? formatGiB(usedBytes) : '—';
                if (diskLimitEl) {
                    diskLimitEl.textContent = limitLabel;
                }
            }
        }

        function number_format(value, decimals) {
            const factor = Math.pow(10, decimals);
            return (Math.round(value * factor) / factor).toFixed(decimals);
        }

        function formatStatusLabel(value) {
            if (!value) {
                return 'Status';
            }
            return String(value).replace(/_/g, ' ').replace(/\b\w/g, function (char) {
                return char.toUpperCase();
            });
        }

        function formatGiB(bytes) {
            if (typeof bytes !== 'number' || !isFinite(bytes)) {
                return '—';
            }
            return (bytes / Math.pow(1024, 3)).toFixed(2) + ' GiB';
        }

        function formatDuration(seconds) {
            const total = Math.max(0, Math.floor(seconds));
            const hrs = Math.floor(total / 3600);
            const mins = Math.floor((total % 3600) / 60);
            const secs = total % 60;
            return String(hrs).padStart(2, '0') + 'h ' + String(mins).padStart(2, '0') + 'm ' + String(secs).padStart(2, '0') + 's';
        }

        startPolling();
        window.addEventListener('beforeunload', stopPolling);

        function attachPowerHandlers() {
            if (!powerEndpoint || powerButtons.length === 0) {
                return;
            }

            powerButtons.forEach(function (button) {
                button.dataset.originalLabel = button.textContent.trim();
                button.addEventListener('click', function () {
                    const signal = button.dataset.powerSignal;
                    if (!signal || button.disabled) {
                        return;
                    }
                    sendPowerSignal(signal, button);
                });
            });
        }

        function attachCopyHandlers() {
            if (copyButtons.length === 0) {
                return;
            }

            copyButtons.forEach(function (button) {
                const labelSpan = button.querySelector('[data-copy-label]');
                button.dataset.originalLabel = labelSpan ? labelSpan.textContent : button.textContent;
                button.addEventListener('click', function () {
                    const value = button.dataset.copyValue || '';
                    if (!value) {
                        return;
                    }

                    const notify = function (success) {
                        if (labelSpan) {
                            const original = button.dataset.originalLabel || labelSpan.textContent;
                            labelSpan.textContent = success ? 'Copied!' : 'Copy failed';
                            labelSpan.classList.add(success ? 'text-success' : 'text-danger');
                            setTimeout(function () {
                                labelSpan.textContent = original;
                                labelSpan.classList.remove('text-success', 'text-danger');
                            }, 1200);
                        }
                    };

                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(value)
                            .then(function () { notify(true); })
                            .catch(function () { fallbackCopy(value, notify); });
                    } else {
                        fallbackCopy(value, notify);
                    }
                });
            });
        }

        function fallbackCopy(value, notify) {
            try {
                window.pterodactylSSO.copy(value);
                notify(true);
            } catch (error) {
                console.error('Fallback copy failed', error);
                notify(false);
            }
        }

        function pushNotification(message, type) {
            if (window.Alpine && Alpine.store && Alpine.store('notifications')) {
                Alpine.store('notifications').addNotification([{ message, type }]);
                return;
            }

            if (type === 'error') {
                console.error(message);
            } else {
                console.log(message);
            }
        }

        function sendPowerSignal(signal, activeButton) {
            if (!powerEndpoint) {
                return;
            }

            setPowerButtonsDisabled(true);
            const originalLabel = activeButton.dataset.originalLabel || activeButton.textContent;
            activeButton.textContent = 'Sending…';

            fetch(powerEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ signal }),
            })
                .then(function (response) {
                    if (!response.ok) {
                        return response.json().then(function (payload) {
                            const message = payload?.message || response.statusText || 'Failed to send signal';
                            throw new Error(message);
                        }).catch(function (error) {
                            throw error instanceof Error ? error : new Error('Failed to send signal');
                        });
                    }
                    return response.json();
                })
                .then(function (payload) {
                    const message = payload?.message || 'Signal sent.';
                    activeButton.textContent = message;
                    setTimeout(function () {
                        activeButton.textContent = originalLabel;
                    }, 1500);
                    setTimeout(fetchMetrics, 1500);
                })
                .catch(function (error) {
                    console.error(error);
                    pushNotification(error.message || 'Failed to send power signal.', 'error');
                    activeButton.textContent = originalLabel;
                })
                .finally(function () {
                    setTimeout(function () {
                        setPowerButtonsDisabled(false);
                    }, 300);
                });
        }

        function setPowerButtonsDisabled(disabled) {
            powerButtons.forEach(function (button) {
                button.disabled = disabled;
                button.classList.toggle('opacity-70', disabled);
            });
        }
    })();
</script>
