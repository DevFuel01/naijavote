/**
 * NaijaVote Cascading Location Selector Controller
 * Handles State -> LGA -> Ward -> (Optional) Polling Unit dynamic AJAX loading.
 */
(function () {
    'use strict';

    /**
     * Initialize cascading dropdowns on any form or explorer panel.
     *
     * @param {Object} cfg
     * @param {HTMLSelectElement} cfg.stateSelect
     * @param {HTMLSelectElement} cfg.lgaSelect
     * @param {HTMLSelectElement|null} [cfg.wardSelect]
     * @param {HTMLSelectElement|null} [cfg.puSelect]
     * @param {HTMLElement|null} [cfg.statusEl]
     * @param {string} [cfg.wardMode='explorer'] 'explorer' | 'registration'
     * @param {string|null} [cfg.initialStateId]
     * @param {string|null} [cfg.initialLgaId]
     * @param {string|null} [cfg.initialWardId]
     * @param {string|null} [cfg.initialPuId]
     * @param {Function|null} [cfg.onPollingUnitSelected]
     */
    function initCascade(cfg) {
        const App = window.NaijaVoteApp;
        const stateEl = cfg.stateSelect;
        const lgaEl = cfg.lgaSelect;
        const wardEl = cfg.wardSelect || null;
        const puEl = cfg.puSelect || null;
        const statusEl = cfg.statusEl || null;
        const wardMode = cfg.wardMode || 'explorer';

        if (!stateEl || !lgaEl || !App) {
            return;
        }

        function setStatus(message, isError) {
            if (!statusEl) return;
            if (!message) {
                statusEl.innerHTML = '';
                statusEl.classList.add('d-none');
                return;
            }
            statusEl.classList.remove('d-none');
            statusEl.className = 'small mt-2 ' + (isError ? 'text-danger' : 'text-muted');
            statusEl.textContent = message;
        }

        function resetSelect(selectEl, placeholder, disable) {
            if (!selectEl) return;
            selectEl.innerHTML = '';
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = placeholder;
            selectEl.appendChild(opt);
            selectEl.disabled = Boolean(disable);
        }

        async function loadLgas(stateId, preselectLgaId, preselectWardId, preselectPuId, silent) {
            resetSelect(lgaEl, 'Loading LGAs...', true);
            resetSelect(wardEl, '-- Select Ward --', true);
            resetSelect(puEl, '-- Select Polling Unit --', true);

            if (!stateId) {
                resetSelect(lgaEl, '-- Select LGA --', true);
                setStatus('');
                return;
            }

            try {
                setStatus('Loading Local Government Areas...');
                const res = await App.fetchJson(App.apiUrl('get-lgas.php', { state_id: stateId }));
                const lgas = res.data || [];

                resetSelect(lgaEl, lgas.length ? '-- Select LGA --' : '-- No LGAs recorded for this state --', lgas.length === 0);

                lgas.forEach(function (lga) {
                    const opt = document.createElement('option');
                    opt.value = String(lga.lga_id);
                    const puCount = Number(lga.pu_count || 0);
                    opt.textContent = lga.lga_name + (puCount > 0 ? ' (' + puCount + ' PUs)' : ' (0 PUs)');
                    lgaEl.appendChild(opt);
                });

                if (lgas.length === 0) {
                    setStatus('This state has no LGAs in the historical assessment database. Select Delta State (25 LGAs) to explore records.');
                } else {
                    setStatus('');
                }

                if (preselectLgaId) {
                    lgaEl.value = String(preselectLgaId);
                    if (lgaEl.value === String(preselectLgaId)) {
                        const targetWard = preselectWardId !== undefined ? preselectWardId : cfg.initialWardId;
                        const targetPu = preselectPuId !== undefined ? preselectPuId : cfg.initialPuId;
                        await loadWards(lgaEl.value, targetWard, targetPu, silent);
                    }
                }
            } catch (err) {
                resetSelect(lgaEl, '-- Failed to load LGAs --', true);
                setStatus(err.message || 'Unable to load LGAs.', true);
            }
        }

        async function loadWards(lgaId, preselectWardId, preselectPuId, silent) {
            if (!wardEl) return;
            resetSelect(wardEl, 'Loading Wards...', true);
            resetSelect(puEl, '-- Select Polling Unit --', true);

            if (!lgaId) {
                resetSelect(wardEl, '-- Select Ward --', true);
                setStatus('');
                return;
            }

            try {
                setStatus('Loading Wards...');
                const res = await App.fetchJson(App.apiUrl('get-wards.php', {
                    lga_id: lgaId,
                    mode: wardMode
                }));
                const wards = res.data || [];

                resetSelect(wardEl, wards.length ? '-- Select Ward --' : '-- No wards found --', wards.length === 0);

                wards.forEach(function (ward) {
                    const opt = document.createElement('option');
                    opt.value = String(ward.uniqueid);
                    if (wardMode === 'explorer') {
                        const cnt = Number(ward.pu_count || 0);
                        opt.textContent = ward.ward_name + ' (' + cnt + (cnt === 1 ? ' PU)' : ' PUs)');
                    } else {
                        opt.textContent = ward.ward_name + (Number(ward.ward_id) > 0 ? ' (Ward #' + ward.ward_id + ')' : '');
                    }
                    wardEl.appendChild(opt);
                });

                setStatus(wards.length ? '' : 'No wards found for the selected LGA.');

                if (preselectWardId) {
                    wardEl.value = String(preselectWardId);
                    if (wardEl.value === String(preselectWardId)) {
                        await loadPollingUnits(lgaId, wardEl.value, preselectPuId, silent);
                    }
                }
            } catch (err) {
                resetSelect(wardEl, '-- Failed to load wards --', true);
                setStatus(err.message || 'Unable to load wards.', true);
            }
        }

        async function loadPollingUnits(lgaId, wardUniqueId, preselectPuId, silent) {
            if (!puEl) return;
            resetSelect(puEl, 'Loading Polling Units...', true);

            if (!lgaId || !wardUniqueId) {
                resetSelect(puEl, '-- Select Polling Unit --', true);
                setStatus('');
                return;
            }

            try {
                setStatus('Loading Polling Units...');
                const res = await App.fetchJson(App.apiUrl('get-polling-units.php', {
                    lga_id: lgaId,
                    ward_uniqueid: wardUniqueId
                }));
                const units = res.data || [];

                resetSelect(puEl, units.length ? '-- Select Polling Unit --' : '-- No polling units in this ward --', units.length === 0);

                units.forEach(function (pu) {
                    const opt = document.createElement('option');
                    opt.value = String(pu.uniqueid);
                    const name = (pu.polling_unit_name && pu.polling_unit_name.trim() !== '')
                        ? pu.polling_unit_name.trim()
                        : ('Polling Unit #' + pu.uniqueid);
                    const code = pu.polling_unit_number ? ' [' + pu.polling_unit_number + ']' : '';
                    const badge = Number(pu.result_count) > 0
                        ? ' — ' + Number(pu.total_votes || 0).toLocaleString('en-US') + ' votes'
                        : ' — No announced results';
                    opt.textContent = name + code + ' (ID: ' + pu.uniqueid + ')' + badge;
                    puEl.appendChild(opt);
                });

                setStatus(units.length ? '' : 'No polling units are linked to this ward in the database.');

                if (preselectPuId) {
                    puEl.value = String(preselectPuId);
                    if (!silent && puEl.value === String(preselectPuId) && typeof cfg.onPollingUnitSelected === 'function') {
                        cfg.onPollingUnitSelected(puEl.value);
                    }
                }
            } catch (err) {
                resetSelect(puEl, '-- Failed to load polling units --', true);
                setStatus(err.message || 'Unable to load polling units.', true);
            }
        }

        async function syncTo(stateId, lgaId, wardId, puId) {
            if (!stateId) {
                stateEl.value = '';
                resetSelect(lgaEl, '-- Select LGA --', true);
                resetSelect(wardEl, '-- Select Ward --', true);
                resetSelect(puEl, '-- Select Polling Unit --', true);
                setStatus('');
                return;
            }
            stateEl.value = String(stateId);
            await loadLgas(String(stateId), lgaId ? String(lgaId) : null, wardId ? String(wardId) : null, puId ? String(puId) : null, true);
        }

        stateEl.addEventListener('change', function () {
            loadLgas(stateEl.value, null, null, null, false);
        });

        lgaEl.addEventListener('change', function () {
            if (wardEl) {
                loadWards(lgaEl.value, null, null, false);
            }
        });

        if (wardEl && puEl) {
            wardEl.addEventListener('change', function () {
                loadPollingUnits(lgaEl.value, wardEl.value, null, false);
            });
        }

        if (puEl) {
            puEl.addEventListener('change', function () {
                if (typeof cfg.onPollingUnitSelected === 'function') {
                    cfg.onPollingUnitSelected(puEl.value);
                }
            });
        }

        // Hydrate initial chain if preselected values exist
        if (cfg.initialStateId && stateEl.value !== String(cfg.initialStateId)) {
            stateEl.value = String(cfg.initialStateId);
        }
        if (stateEl.value) {
            loadLgas(stateEl.value, cfg.initialLgaId || null, cfg.initialWardId || null, cfg.initialPuId || null, true);
        }

        return {
            reloadLgas: loadLgas,
            reloadWards: loadWards,
            reloadPollingUnits: loadPollingUnits,
            syncTo: syncTo
        };
    }

    window.NaijaVoteCascade = {
        init: initCascade
    };
})();
