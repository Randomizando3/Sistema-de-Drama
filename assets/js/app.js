(function () {
    const APP_CACHE_NAME = 'dramaflix-pwa-v5';
    const installButtons = Array.from(document.querySelectorAll('[data-install]'));
    let deferredInstall = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstall = event;
        installButtons.forEach((button) => {
            button.hidden = false;
        });
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker
                .register('sw.php?v=5')
                .then((registration) => registration.update())
                .catch(() => {});
        });
    }

    if ('caches' in window) {
        caches.keys()
            .then((keys) => Promise.all(
                keys
                    .filter((key) => key.startsWith('dramaflix-pwa-') && key !== APP_CACHE_NAME)
                    .map((key) => caches.delete(key))
            ))
            .catch(() => {});
    }

    const discoveryTabs = document.querySelector('[data-discovery-tabs]');
    if (discoveryTabs) {
        const activeDiscoveryTab = discoveryTabs.querySelector('.active');
        if (activeDiscoveryTab) {
            window.requestAnimationFrame(() => {
                const targetLeft = activeDiscoveryTab.offsetLeft - ((discoveryTabs.clientWidth - activeDiscoveryTab.clientWidth) / 2);
                discoveryTabs.scrollTo({
                    left: Math.max(0, targetLeft),
                    behavior: 'auto'
                });
            });
        }
    }

    document.querySelectorAll('[data-discover-category-rotator]').forEach((rotator) => {
        const panels = Array.from(rotator.querySelectorAll('[data-discover-category-panel]'));
        if (panels.length < 2) {
            return;
        }

        let activePanel = panels.findIndex((panel) => panel.classList.contains('active'));
        activePanel = activePanel >= 0 ? activePanel : 0;

        window.setInterval(() => {
            panels[activePanel].classList.remove('active');
            activePanel = (activePanel + 1) % panels.length;
            panels[activePanel].classList.add('active');
        }, 5000);
    });

    const isAdminPage = document.body.classList.contains('page-admin');
    const showAdminSuccessModal = (message = 'Salvo com sucesso.') => {
        if (!isAdminPage || typeof HTMLDialogElement === 'undefined') {
            return false;
        }

        document.querySelectorAll('[data-admin-success-dialog]').forEach((dialog) => dialog.remove());

        const dialog = document.createElement('dialog');
        dialog.className = 'admin-modal admin-success-modal';
        dialog.setAttribute('data-admin-success-dialog', '');

        const panel = document.createElement('div');
        panel.className = 'admin-modal-panel admin-success-panel';

        const icon = document.createElement('div');
        icon.className = 'admin-success-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = '\u2713';

        const title = document.createElement('h2');
        title.textContent = 'Salvo com sucesso';

        const copy = document.createElement('p');
        copy.textContent = message || 'As alteracoes foram aplicadas.';

        const closeButton = document.createElement('button');
        closeButton.className = 'btn primary compact';
        closeButton.type = 'button';
        closeButton.textContent = 'OK';

        panel.append(icon, title, copy, closeButton);
        dialog.appendChild(panel);
        document.body.appendChild(dialog);

        closeButton.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => dialog.remove());
        dialog.showModal();

        return true;
    };

    const adminSuccessFlashes = isAdminPage ? Array.from(document.querySelectorAll('.flash.success')) : [];
    if (adminSuccessFlashes.length > 0) {
        const message = adminSuccessFlashes
            .map((flash) => flash.textContent.trim())
            .filter(Boolean)
            .join(' ');
        adminSuccessFlashes.forEach((flash) => flash.remove());
        document.querySelectorAll('.flash-stack').forEach((stack) => {
            if (!stack.children.length) {
                stack.remove();
            }
        });
        showAdminSuccessModal(message || 'Salvo com sucesso.');
    }

    document.querySelectorAll('.flash').forEach((flash) => {
        setTimeout(() => {
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-6px)';
            flash.style.transition = 'opacity 180ms ease, transform 180ms ease';
        }, 5200);
    });

    const showFlash = (message, type = 'success') => {
        if (!message) {
            return;
        }

        if (type === 'success' && showAdminSuccessModal(message)) {
            return;
        }

        let stack = document.querySelector('.flash-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'flash-stack';
            stack.setAttribute('role', 'status');
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }

        const flash = document.createElement('div');
        flash.className = `flash ${type}`;
        flash.textContent = message;
        stack.appendChild(flash);
        window.setTimeout(() => {
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-6px)';
            flash.style.transition = 'opacity 180ms ease, transform 180ms ease';
            window.setTimeout(() => flash.remove(), 220);
        }, 3600);
    };

    const markInstallBonusClaimed = (data = {}) => {
        document.querySelectorAll('[data-install-bonus-eligible]').forEach((button) => {
            button.classList.remove('install-bonus-spotlight');
            button.removeAttribute('data-install-bonus-eligible');
            button.querySelectorAll('.install-bonus-callout').forEach((node) => node.remove());
        });

        if (data.premium_until_label) {
            document.querySelectorAll('[data-premium-until-label]').forEach((node) => {
                node.textContent = `VIP ate ${data.premium_until_label}`;
            });
        }

        if (data.bonus_remaining_label) {
            document.querySelectorAll('[data-premium-until-label]').forEach((node) => {
                node.textContent = `Bonus VIP: ${data.bonus_remaining_label}`;
            });
        }
    };

    document.addEventListener('click', (event) => {
        const dismiss = event.target && event.target.closest ? event.target.closest('[data-install-bonus-dismiss]') : null;
        if (!dismiss) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        if (typeof event.stopImmediatePropagation === 'function') {
            event.stopImmediatePropagation();
        }
        dismiss.closest('.install-bonus-callout')?.remove();
    }, true);

    document.addEventListener('keydown', (event) => {
        const dismiss = event.target && event.target.closest ? event.target.closest('[data-install-bonus-dismiss]') : null;
        if (!dismiss || !['Enter', ' '].includes(event.key)) {
            return;
        }

        event.preventDefault();
        dismiss.closest('.install-bonus-callout')?.remove();
    });

    const claimInstallBonus = async (button) => {
        if (!button || !button.hasAttribute('data-install-bonus-eligible')) {
            return;
        }

        const action = button.dataset.installBonusAction || '';
        if (!action) {
            return;
        }

        const formData = new FormData();
        formData.set('_ajax', '1');
        formData.set('_csrf', window.AppConfig?.csrf || '');

        try {
            const response = await fetch(action, {
                method: 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await response.json();
            if (!response.ok || !data.ok) {
                showFlash(data.message || 'Nao foi possivel ativar o bonus.', 'warning');
                return;
            }

            markInstallBonusClaimed(data);
            window.setTimeout(() => {
                showFlash(data.message || 'VIP gratis ativado.', data.claimed ? 'success' : 'warning');
            }, 10000);
        } catch (error) {
            showFlash('Nao foi possivel ativar o bonus agora.', 'warning');
        }
    };

    installButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            if (button.dataset.installBonusAuth === '0') {
                showFlash('Crie sua conta para ganhar o VIP gratis ao adicionar o app.', 'warning');
            } else {
                await claimInstallBonus(button);
            }

            if (deferredInstall) {
                deferredInstall.prompt();
                await deferredInstall.userChoice;
                deferredInstall = null;
                installButtons.forEach((installButton) => {
                    if (!installButton.hasAttribute('data-install-bonus-eligible')) {
                        installButton.hidden = true;
                    }
                });
            }
        });
    });

    const formatNumber = (value) => new Intl.NumberFormat('pt-BR').format(Number.parseInt(value || '0', 10));
    const updateCoinBalances = (coins) => {
        if (typeof coins === 'undefined' || coins === null) {
            return;
        }

        document.querySelectorAll('[data-coin-balance] .coin-value').forEach((node) => {
            node.textContent = formatNumber(coins);
        });

        document.querySelectorAll('[data-async-form="redeem"]').forEach((form) => {
            const button = form.querySelector('button[type="submit"]');
            const cost = Number.parseInt(form.dataset.cost || '0', 10);
            if (!button || Number.isNaN(cost)) {
                return;
            }

            const canRedeem = Number.parseInt(coins, 10) >= cost;
            button.disabled = !canRedeem;
            button.textContent = canRedeem ? 'Trocar' : 'Coins insuficientes';
        });
    };

    const handleAsyncResult = (form, data) => {
        const type = form.dataset.asyncForm;
        if (type === 'like') {
            const button = form.querySelector('button');
            if (button) {
                button.classList.toggle('active', Boolean(data.liked));
                button.setAttribute('aria-label', data.liked ? 'Curtido' : 'Curtir');
                button.setAttribute('title', data.liked ? 'Curtido' : 'Curtir');
                button.disabled = false;
            }
            form.querySelectorAll('[data-like-count]').forEach((node) => {
                node.textContent = formatNumber(data.likes);
            });
        }

        if (type === 'favorite') {
            const button = form.querySelector('[data-favorite-button], button');
            if (button) {
                button.classList.toggle('active', Boolean(data.favorited));
                if (!button.hasAttribute('data-favorite-keep-icon')) {
                    button.textContent = data.favorited ? '*' : '+';
                }
                button.querySelectorAll('[data-favorite-label]').forEach((label) => {
                    label.textContent = data.favorited ? 'Favorito' : 'Favoritar';
                });
                button.setAttribute('aria-label', data.favorited ? 'Favoritado' : 'Favoritar');
                button.setAttribute('title', data.favorited ? 'Favoritado' : 'Favoritar');
                button.disabled = false;
            }
            if (data.drama_id && typeof data.favorite_total !== 'undefined') {
                document.querySelectorAll(`[data-favorite-count="${data.drama_id}"]`).forEach((node) => {
                    node.textContent = formatNumber(data.favorite_total);
                });
            }
            updateCoinBalances(data.coins);
        }

        if (type === 'checkin') {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                const label = button.querySelector('[data-checkin-button-label]');
                if (label) {
                    label.textContent = 'Coletado hoje';
                } else {
                    button.textContent = 'Coletado hoje';
                }
            }
            updateCoinBalances(data.coins);
            document.querySelectorAll('[data-checkin-status]').forEach((node) => {
                node.textContent = data.already ? 'Coletado hoje' : `Dia ${data.streak || 1} coletado`;
            });
            document.querySelectorAll('[data-checkin-day]').forEach((day) => {
                const value = Number.parseInt(day.dataset.checkinDay || '0', 10);
                day.classList.toggle('done', value <= Number.parseInt(data.streak || '0', 10));
            });
        }

        if (type === 'mission') {
            const button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Coletada';
            }
            updateCoinBalances(data.coins);
        }

        if (type === 'redeem') {
            updateCoinBalances(data.coins);
            const premiumText = data.premium_until ? ` VIP ate ${data.premium_until}` : '';
            showFlash(`${data.message || 'Troca concluida.'}${premiumText}`, 'success');
            return;
        }

        showFlash(data.message || 'Atualizado.', data.ok ? 'success' : 'warning');
    };

    const pendingAsyncForms = new WeakSet();
    const submitAsyncForm = async (form, submitter = null) => {
        if (!form) {
            return;
        }

        if (pendingAsyncForms.has(form)) {
            return;
        }

        pendingAsyncForms.add(form);
        submitter = submitter || form.querySelector('button[type="submit"]');
        if (submitter) {
            submitter.disabled = true;
        }

        try {
            const formData = new FormData(form);
            formData.set('_ajax', '1');
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                body: formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await response.json();
            if (!response.ok || !data.ok) {
                showFlash(data.message || 'Nao foi possivel atualizar.', 'warning');
                if (submitter) {
                    submitter.disabled = false;
                }
                return;
            }

            handleAsyncResult(form, data);
        } catch (error) {
            showFlash('Nao foi possivel atualizar agora.', 'warning');
            if (submitter) {
                submitter.disabled = false;
            }
        } finally {
            pendingAsyncForms.delete(form);
        }
    };

    document.addEventListener('click', (event) => {
        const submitter = event.target && event.target.closest ? event.target.closest('button[type="submit"]') : null;
        const form = submitter && submitter.form && submitter.form.matches('[data-async-form]') ? submitter.form : null;
        if (!form) {
            return;
        }

        event.preventDefault();
        submitAsyncForm(form, submitter);
    }, true);

    document.addEventListener('submit', (event) => {
        const form = event.target && event.target.matches && event.target.matches('[data-async-form]') ? event.target : null;
        if (!form) {
            return;
        }

        event.preventDefault();
        submitAsyncForm(form, event.submitter || form.querySelector('button[type="submit"]'));
    }, true);

    const heroSlider = document.querySelector('[data-hero-slider]');
    if (heroSlider) {
        const slides = Array.from(heroSlider.querySelectorAll('[data-hero-slide]'));
        const dots = Array.from(heroSlider.querySelectorAll('[data-hero-dot]'));
        let activeSlide = 0;
        let timer = null;

        const showSlide = (index) => {
            activeSlide = (index + slides.length) % slides.length;
            slides.forEach((slide, slideIndex) => {
                slide.classList.toggle('active', slideIndex === activeSlide);
            });
            dots.forEach((dot, dotIndex) => {
                dot.classList.toggle('active', dotIndex === activeSlide);
            });
        };

        const schedule = () => {
            if (slides.length < 2) {
                return;
            }
            window.clearInterval(timer);
            timer = window.setInterval(() => showSlide(activeSlide + 1), 6200);
        };

        dots.forEach((dot, index) => {
            dot.addEventListener('click', () => {
                showSlide(index);
                schedule();
            });
        });

        schedule();
    }

    document.querySelectorAll('[data-banner-picker]').forEach((picker) => {
        const limit = Number.parseInt(picker.dataset.bannerLimit || '5', 10);
        const status = picker.querySelector('[data-banner-status]');
        const checkboxes = Array.from(picker.querySelectorAll('input[name="banner_dramas[]"]'));

        const checkedCount = () => checkboxes.filter((checkbox) => checkbox.checked).length;
        const setStatus = (message) => {
            const count = checkedCount();
            if (status) {
                status.textContent = message || `${count}/${limit} selecionados`;
                status.classList.toggle('is-over-limit', count > limit || Boolean(message));
            }
        };

        checkboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                if (checkbox.checked && checkedCount() > limit) {
                    checkbox.checked = false;
                    setStatus(`Limite de ${limit} banners`);
                    return;
                }

                setStatus('');
            });
        });

        picker.addEventListener('submit', (event) => {
            if (checkedCount() <= limit) {
                return;
            }

            event.preventDefault();
            setStatus(`Selecione no maximo ${limit}`);
        });

        setStatus('');
    });

    document.querySelectorAll('[data-upload-progress-form]').forEach((form) => {
        const fileInput = form.querySelector('input[name="drama_video_file"]');
        const statusPanel = form.querySelector('[data-upload-status]');
        const progress = form.querySelector('[data-upload-progress]');
        const percent = form.querySelector('[data-upload-percent]');
        const state = form.querySelector('[data-upload-state]');
        const error = form.querySelector('[data-upload-error]');

        const setProgress = (value, message = '') => {
            const normalized = Math.max(0, Math.min(100, Math.round(value)));
            if (progress) {
                progress.value = normalized;
            }
            if (percent) {
                percent.textContent = `${normalized}%`;
            }
            if (message && state) {
                state.textContent = message;
            }
        };

        form.addEventListener('submit', (event) => {
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                return;
            }

            event.preventDefault();
            const selectedFile = fileInput.files[0];
            if (!/\.(mp4|mov|avi)$/i.test(selectedFile.name || '')) {
                if (statusPanel) {
                    statusPanel.hidden = false;
                }
                setProgress(0, 'Formato invalido');
                if (error) {
                    error.textContent = 'Envie um video em MP4, MOV ou AVI.';
                }
                return;
            }

            const submitter = event.submitter || form.querySelector('button[type="submit"]');
            if (submitter) {
                submitter.disabled = true;
            }
            if (statusPanel) {
                statusPanel.hidden = false;
            }
            if (error) {
                error.textContent = '';
            }
            setProgress(0, 'Preparando envio');

            const xhr = new XMLHttpRequest();
            xhr.upload.addEventListener('progress', (progressEvent) => {
                if (!progressEvent.lengthComputable) {
                    setProgress(0, 'Enviando video');
                    return;
                }
                setProgress((progressEvent.loaded / progressEvent.total) * 100, 'Enviando video');
            });

            xhr.addEventListener('load', () => {
                if (xhr.status >= 200 && xhr.status < 400) {
                    setProgress(100, 'Upload concluido');
                    window.location.href = xhr.responseURL || form.action;
                    return;
                }

                if (submitter) {
                    submitter.disabled = false;
                }
                setProgress(0, 'Falha no envio');
                if (error) {
                    error.textContent = 'Nao foi possivel enviar o video. Verifique o formato e tente novamente.';
                }
            });

            xhr.addEventListener('error', () => {
                if (submitter) {
                    submitter.disabled = false;
                }
                setProgress(0, 'Falha no envio');
                if (error) {
                    error.textContent = 'Erro de conexao durante o upload.';
                }
            });

            xhr.open((form.method || 'POST').toUpperCase(), form.action);
            xhr.send(new FormData(form));
        });
    });

    const adminShell = document.querySelector('[data-admin-shell]');
    const adminSidebarToggle = document.querySelector('[data-admin-sidebar-toggle]');
    if (adminShell && adminSidebarToggle) {
        const storageKey = 'drama-admin-sidebar-collapsed-v3';
        const setCollapsed = (collapsed) => {
            adminShell.classList.toggle('sidebar-collapsed', collapsed);
            adminSidebarToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            adminSidebarToggle.setAttribute('title', collapsed ? 'Expandir menu' : 'Recolher menu');
        };

        const storedCollapsed = window.localStorage.getItem(storageKey);
        setCollapsed(storedCollapsed === null ? true : storedCollapsed !== '0');
        adminSidebarToggle.addEventListener('click', () => {
            const collapsed = !adminShell.classList.contains('sidebar-collapsed');
            window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
            setCollapsed(collapsed);
        });
    }

    document.querySelectorAll('[data-admin-modal]').forEach((modal) => {
        const openModal = () => {
            if (typeof modal.showModal === 'function' && !modal.open) {
                modal.showModal();
            }
        };

        if (modal.hasAttribute('data-admin-modal-auto')) {
            openModal();
        }

        modal.querySelectorAll('[data-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => modal.close());
        });

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                modal.close();
            }
        });
    });

    document.querySelectorAll('[data-notification-details]').forEach((details) => {
        let sent = false;
        details.addEventListener('toggle', () => {
            if (!details.open || sent || !details.dataset.action) {
                return;
            }

            sent = true;
            const body = new URLSearchParams();
            body.set('_csrf', window.AppConfig && window.AppConfig.csrf ? window.AppConfig.csrf : '');

            fetch(details.dataset.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': window.AppConfig && window.AppConfig.csrf ? window.AppConfig.csrf : ''
                },
                body: body.toString()
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((payload) => {
                    if (!payload || !payload.ok) {
                        sent = false;
                        return;
                    }

                    details.querySelectorAll('.notification-unseen-count').forEach((counter) => {
                        counter.textContent = '0';
                        if (counter.closest('.notification-button')) {
                            counter.hidden = true;
                        }
                    });
                    details.querySelectorAll('.notification-list article.unread').forEach((item) => {
                        item.classList.remove('unread');
                    });
                })
                .catch(() => {
                    sent = false;
                });
        });
    });

    const watchScreen = document.querySelector('[data-watch-screen]');
    const shareButton = document.querySelector('[data-share]');
    const adOverlay = document.querySelector('[data-ad-overlay]');
    if (adOverlay) {
        const closeButton = adOverlay.querySelector('[data-ad-close]');
        let remaining = Math.max(1, Number(adOverlay.dataset.adDuration || 5));
        const closeAd = () => {
            adOverlay.classList.add('hidden');
            window.setTimeout(() => adOverlay.remove(), 220);
        };
        const updateAdButton = () => {
            if (!closeButton) {
                return;
            }
            if (remaining > 0) {
                closeButton.textContent = `Continuar em ${remaining}s`;
                closeButton.disabled = true;
                return;
            }
            closeButton.textContent = 'Continuar';
            closeButton.disabled = false;
        };
        updateAdButton();
        const adTimer = window.setInterval(() => {
            remaining -= 1;
            updateAdButton();
            if (remaining <= 0) {
                window.clearInterval(adTimer);
                window.setTimeout(closeAd, 350);
            }
        }, 1000);
        if (closeButton) {
            closeButton.addEventListener('click', closeAd);
        }
    }

    if (shareButton) {
        shareButton.addEventListener('click', async () => {
            const payload = {
                title: window.AppConfig && window.AppConfig.shareTitle ? window.AppConfig.shareTitle : document.title,
                url: window.location.href
            };
            if (navigator.share) {
                await navigator.share(payload).catch(() => {});
                return;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(payload.url).catch(() => {});
            }
        });
    }

    const player = document.querySelector('#episodePlayer');
    if (!player) {
        return;
    }

    const progressUrl = window.AppConfig && window.AppConfig.progressUrl;
    const startAt = Number(player.dataset.start || 0);
    const episodeId = player.dataset.episodeId;
    const dramaId = player.dataset.dramaId;
    const playToggle = document.querySelector('[data-play-toggle]');
    const trialOverlay = document.querySelector('[data-watch-trial-overlay]');
    const bonusPill = document.querySelector('[data-watch-bonus-pill]');
    const bonusRemainingLabel = document.querySelector('[data-watch-bonus-remaining]');
    const bonusState = {
        active: player.dataset.watchBonusActive === '1',
        remaining: Number.parseFloat(player.dataset.watchBonusRemaining || '0'),
        carry: 0,
        lastTick: null,
        expired: false,
        expireSyncing: false
    };
    let lastSent = 0;
    let controlsTimer = null;

    const formatBonusRemaining = (seconds) => {
        const safeSeconds = Math.max(0, Math.ceil(seconds));
        const minutes = Math.max(0, Math.ceil(safeSeconds / 60));
        return `${minutes} min`;
    };

    const updateBonusDisplay = () => {
        if (!bonusState.active || !bonusRemainingLabel) {
            return;
        }

        bonusRemainingLabel.textContent = formatBonusRemaining(bonusState.remaining);
    };

    const stopForTrialLimit = () => {
        if (bonusState.expired) {
            return;
        }

        bonusState.expired = true;
        bonusState.active = false;
        bonusState.remaining = 0;
        if (bonusPill) {
            bonusPill.remove();
        }
        player.pause();
        if (watchScreen) {
            watchScreen.classList.remove('is-playing');
            watchScreen.classList.add('controls-visible');
        }
        if (trialOverlay) {
            trialOverlay.hidden = false;
        }
    };

    const trackBonusPlayback = () => {
        if (!bonusState.active || bonusState.expired) {
            bonusState.lastTick = null;
            return;
        }

        if (player.paused || player.ended || player.seeking) {
            bonusState.lastTick = null;
            return;
        }

        const now = window.performance ? window.performance.now() : Date.now();
        if (bonusState.lastTick === null) {
            bonusState.lastTick = now;
            return;
        }

        const delta = Math.max(0, Math.min(5, (now - bonusState.lastTick) / 1000));
        bonusState.lastTick = now;
        if (delta <= 0) {
            return;
        }

        bonusState.carry += delta;
        bonusState.remaining = Math.max(0, bonusState.remaining - delta);
        updateBonusDisplay();

        if (bonusState.remaining <= 0 && !bonusState.expireSyncing) {
            bonusState.expireSyncing = true;
            window.setTimeout(() => sendProgress(true), 0);
            window.setTimeout(() => {
                if (bonusState.expireSyncing) {
                    stopForTrialLimit();
                }
            }, 1800);
        }
    };

    const collectWatchDelta = () => {
        trackBonusPlayback();
        if (!bonusState.active || bonusState.expired) {
            return 0;
        }

        const delta = Math.min(30, Math.floor(bonusState.carry));
        if (delta > 0) {
            bonusState.carry -= delta;
        }

        return delta;
    };

    const setControlsVisible = (visible) => {
        if (!watchScreen) {
            return;
        }
        watchScreen.classList.toggle('controls-visible', visible);
    };

    const revealControls = () => {
        setControlsVisible(true);
        window.clearTimeout(controlsTimer);
        if (!player.paused) {
            controlsTimer = window.setTimeout(() => setControlsVisible(false), 2600);
        }
    };

    player.addEventListener('loadedmetadata', () => {
        if (startAt > 5 && startAt < player.duration - 5) {
            player.currentTime = startAt;
        }
    });

    const sendProgress = (force = false) => {
        if (!progressUrl || !episodeId || !dramaId || Number.isNaN(player.duration)) {
            return;
        }

        const now = Date.now();
        if (!force && now - lastSent < 6500) {
            return;
        }
        lastSent = now;

        const payload = {
            _csrf: window.AppConfig.csrf,
            episode_id: episodeId,
            drama_id: dramaId,
            seconds: Math.floor(player.currentTime || 0),
            duration: Math.floor(player.duration || 0),
            watch_delta: collectWatchDelta()
        };

        fetch(progressUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': window.AppConfig.csrf
            },
            body: JSON.stringify(payload),
            keepalive: true
        })
            .then((response) => response.json())
            .then((data) => {
                if (!data || !data.ok) {
                    return;
                }

                if (typeof data.bonus_remaining_seconds !== 'undefined') {
                    bonusState.remaining = Number.parseFloat(data.bonus_remaining_seconds || '0');
                    bonusState.carry = 0;
                    bonusState.expireSyncing = false;
                    updateBonusDisplay();
                }

                if (data.bonus_expired) {
                    stopForTrialLimit();
                }
            })
            .catch(() => {});
    };

    updateBonusDisplay();
    window.setInterval(trackBonusPlayback, 1000);
    player.addEventListener('timeupdate', () => sendProgress());
    player.addEventListener('pause', () => sendProgress(true));
    player.addEventListener('ended', () => sendProgress(true));
    window.addEventListener('beforeunload', () => sendProgress(true));

    const togglePlayback = async () => {
        if (player.paused) {
            await player.play().catch(() => {});
            return;
        }
        player.pause();
    };

    if (playToggle) {
        playToggle.addEventListener('click', togglePlayback);
    }

    player.addEventListener('play', () => {
        if (watchScreen) {
            watchScreen.classList.add('is-playing');
        }
        setControlsVisible(false);
    });

    player.addEventListener('pause', () => {
        if (watchScreen) {
            watchScreen.classList.remove('is-playing');
        }
        setControlsVisible(true);
    });

    player.addEventListener('ended', () => {
        if (watchScreen) {
            watchScreen.classList.remove('is-playing');
        }
        setControlsVisible(true);
    });

    if (watchScreen) {
        watchScreen.addEventListener('click', async (event) => {
            if (event.target.closest('a, button, form')) {
                return;
            }
            await togglePlayback();
        });
    }

    const pipButton = document.querySelector('[data-pip]');
    if (pipButton) {
        pipButton.addEventListener('click', async () => {
            if (document.pictureInPictureElement) {
                await document.exitPictureInPicture();
                return;
            }
            if (document.pictureInPictureEnabled) {
                await player.requestPictureInPicture().catch(() => {});
            }
        });
    }

    const castButton = document.querySelector('[data-cast]');
    if (castButton) {
        castButton.addEventListener('click', async () => {
            if (player.remote && typeof player.remote.prompt === 'function') {
                await player.remote.prompt().catch(() => {});
            } else {
                alert('Transmissão não disponível neste navegador.');
            }
        });
    }
})();
