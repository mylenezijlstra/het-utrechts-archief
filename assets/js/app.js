// assets/js/app.js - Main Application Controller for Het Utrechts Archief

class HuaApp {
    constructor() {
        this.points = [];
        this.currentPoint = null;
        this.currentLang = 'nl';
        this.video = null;
        this.map = null;
        this.idleTimer = null;
        this.totalDuration = 182; // 03:02 video
        this.isScrubbing = false;
    }

    async init() {
        this.video = document.getElementById('hua-video');
        
        // 1. Fetch points from API
        try {
            const resp = await fetch('api/points.php');
            const data = await resp.json();
            if (data.status === 'success') {
                this.points = data.data;
            }
        } catch (e) {
            console.error("Fout bij laden van routepunten:", e);
        }

        // 2. Initialize Map
        this.map = new HuaCanalMap('canal-map', (point) => {
            this.seekToPoint(point.id);
        });
        this.map.init(this.points);

        // 3. Render Mini-Map / Canal Route bar
        this.renderMinimap();

        // 4. Setup Scrubber & Markers
        this.setupScrubberMarkers();

        // 5. Setup Video Events & Touch Gestures
        this.setupVideoEvents();
        this.setupFullscreenControls();
        this.setupTouchGestures();

        // 6. Setup UI Event Listeners (Lang, Modals, Quiz)
        this.setupEventListeners();

        // 7. Start the inactivity timer for automatic muted playback
        this.resetIdleTimer();

        // Show start modal by default
        this.openModal('modal-start');

        // Set initial point
        if (this.points.length > 0) {
            this.updateActivePoint(this.points[0]);
        }
    }

    renderMinimap() {
        const container = document.getElementById('minimap-nodes');
        if (!container) return;
        container.innerHTML = '';

        this.points.forEach(p => {
            const btn = document.createElement('button');
            btn.className = 'minimap-node';
            btn.id = `minimap-node-${p.id}`;
            btn.setAttribute('aria-label', p.title_nl);
            btn.innerHTML = `
                <div class="minimap-node-circle">${p.code}</div>
                <div class="minimap-node-label">${this.currentLang === 'nl' ? p.title_nl : p.title_en}</div>
            `;
            btn.addEventListener('click', () => {
                this.seekToPoint(p.id);
            });
            container.appendChild(btn);
        });
    }

    setupScrubberMarkers() {
        const markersContainer = document.getElementById('scrubber-markers');
        if (!markersContainer) return;
        markersContainer.innerHTML = '';

        this.points.forEach(p => {
            const pct = (p.video_start_sec / this.totalDuration) * 100;
            const el = document.createElement('div');
            el.className = 'scrubber-marker';
            el.style.left = `${pct}%`;
            el.title = `${p.code}. ${p.title_nl}`;
            markersContainer.appendChild(el);
        });
    }

    setupVideoEvents() {
        if (!this.video) return;

        // Track whether metadata is loaded so seekToPoint can work
        this.videoReady = false;

        this.video.addEventListener('loadedmetadata', () => {
            this.videoReady = true;
            if (this.video.duration && !isNaN(this.video.duration) && this.video.duration > 0) {
                this.totalDuration = this.video.duration;
                this.setupScrubberMarkers();
                this.updateScrubber(this.video.currentTime);
            }
            // Apply any pending seek
            if (this._pendingSeek !== undefined) {
                this.video.currentTime = this._pendingSeek;
                this._pendingSeek = undefined;
            }
        });

        this.video.addEventListener('canplay', () => {
            this.videoReady = true;
        });

        this.video.addEventListener('timeupdate', () => {
            if (this.isScrubbing) return;
            const curTime = this.video.currentTime;
            this.updateScrubber(curTime);
            if (this.map) {
                this.map.updateBoatProgress(curTime, this.totalDuration);
            }

            // Find current active point based on start & end time
            const activePt = this.points.find(p => curTime >= p.video_start_sec && curTime < p.video_end_sec);
            if (activePt && (!this.currentPoint || activePt.id !== this.currentPoint.id)) {
                this.updateActivePoint(activePt);
            }
        });

        const playSvg = '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>';
        const pauseSvg = '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>';

        const setPlayState = (isPlaying) => {
            const icon = document.getElementById('play-icon');
            const btn = document.getElementById('btn-play');
            if (icon) icon.innerHTML = isPlaying ? pauseSvg : playSvg;
            if (btn) btn.setAttribute('aria-label', isPlaying ? 'Pauzeren' : 'Afspelen');
        };

        this.video.addEventListener('play', () => setPlayState(true));
        this.video.addEventListener('pause', () => setPlayState(false));
        this.video.addEventListener('ended', () => setPlayState(false));

        // Click & Drag Scrubbing on timeline
        const scrubberContainer = document.getElementById('scrubber-container');
        const scrubberTrack = document.getElementById('scrubber-track');

        const getScrubTime = (e) => {
            const targetTrack = scrubberTrack || scrubberContainer;
            const rect = targetTrack.getBoundingClientRect();
            let clientX = e.clientX;
            if (e.touches && e.touches.length > 0) {
                clientX = e.touches[0].clientX;
            }
            if (clientX === undefined) return null;
            const clickX = clientX - rect.left;
            const ratio = Math.max(0, Math.min(1, clickX / rect.width));
            return ratio * this.totalDuration;
        };

        const applyScrub = (targetTime) => {
            if (targetTime === null) return;
            this.video.currentTime = targetTime;
            this.updateScrubber(targetTime);
            if (this.map) {
                this.map.updateBoatProgress(targetTime, this.totalDuration);
            }
        };

        if (scrubberContainer) {
            scrubberContainer.addEventListener('mousedown', (e) => {
                e.stopPropagation();
                this.isScrubbing = true;
                applyScrub(getScrubTime(e));
            });

            window.addEventListener('mousemove', (e) => {
                if (this.isScrubbing) {
                    applyScrub(getScrubTime(e));
                }
            });

            window.addEventListener('mouseup', () => {
                this.isScrubbing = false;
            });

            // Non-passive so we can stopPropagation and prevent video-card swipe gesture
            scrubberContainer.addEventListener('touchstart', (e) => {
                e.stopPropagation();
                this.isScrubbing = true;
                applyScrub(getScrubTime(e));
            }, { passive: false });

            window.addEventListener('touchmove', (e) => {
                if (this.isScrubbing) {
                    applyScrub(getScrubTime(e));
                }
            }, { passive: true });

            window.addEventListener('touchend', () => {
                this.isScrubbing = false;
            });
        }
    }

    updateScrubber(curTime) {
        const pct = Math.max(0, Math.min(100, (curTime / this.totalDuration) * 100));
        const fill = document.getElementById('scrubber-fill');
        const miniFill = document.getElementById('minimap-line-progress');
        const timeDisplay = document.getElementById('time-display');

        if (fill) fill.style.width = `${pct}%`;
        if (miniFill) miniFill.style.width = `${pct}%`;
        if (timeDisplay) {
            timeDisplay.textContent = `${this.formatTime(curTime)} / ${this.formatTime(this.totalDuration)}`;
        }
    }

    updateActivePoint(point) {
        this.currentPoint = point;

        // Update Info Card
        const titleEl = document.getElementById('info-title');
        const badgeEl = document.getElementById('info-badge');
        const descEl = document.getElementById('info-desc');

        const title = this.currentLang === 'nl' ? point.title_nl : point.title_en;
        const desc = this.currentLang === 'nl' ? point.description_nl : point.description_en;

        if (titleEl) titleEl.textContent = title;
        if (descEl) descEl.textContent = desc;
        if (badgeEl) {
            badgeEl.textContent = point.is_bridge ? (this.currentLang === 'nl' ? 'Historische Brug' : 'Historic Bridge') : (this.currentLang === 'nl' ? 'Werven & Handel' : 'Wharf & Trade');
            badgeEl.style.backgroundColor = point.is_bridge ? 'var(--hua-red)' : 'var(--hua-teal-dark)';
            badgeEl.style.color = '#ffffff';
        }

        // Update Photos Gallery
        this.renderGallery(point.images);

        // Update Map Marker Highlight
        if (this.map) {
            this.map.highlightPoint(point.id);
        }

        // Update Minimap Active State
        document.querySelectorAll('.minimap-node').forEach(node => node.classList.remove('active'));
        const activeNode = document.getElementById(`minimap-node-${point.id}`);
        if (activeNode) {
            activeNode.classList.add('active');
        }
    }

    renderGallery(images) {
        const grid = document.getElementById('gallery-grid');
        if (!grid) return;
        grid.innerHTML = '';

        if (!images || images.length === 0) {
            grid.innerHTML = `<p style="color: #888; font-size: 0.9rem;">${this.currentLang === 'nl' ? 'Geen afbeeldingen beschikbaar' : 'No images available'}</p>`;
            return;
        }

        images.forEach(img => {
            const thumb = document.createElement('div');
            thumb.className = 'gallery-thumb';
            thumb.tabIndex = 0;
            thumb.setAttribute('role', 'button');
            const alt = this.currentLang === 'nl' ? (img.alt_text_nl || img.caption_nl) : (img.alt_text_en || img.caption_en);
            const caption = this.currentLang === 'nl' ? img.caption_nl : img.caption_en;

            thumb.innerHTML = `
                <img src="${img.image_path}" alt="${alt}" loading="lazy">
                <div class="gallery-thumb-overlay">${caption || alt}</div>
            `;

            const openLight = () => this.openLightbox(img);
            thumb.addEventListener('click', openLight);
            thumb.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openLight();
                }
            });

            grid.appendChild(thumb);
        });
    }

    openLightbox(img) {
        const modalImg = document.getElementById('lightbox-img');
        const modalCaption = document.getElementById('lightbox-caption');

        const caption = this.currentLang === 'nl' ? img.caption_nl : img.caption_en;
        const alt = this.currentLang === 'nl' ? img.alt_text_nl : img.alt_text_en;

        if (modalImg) {
            modalImg.src = img.image_path;
            modalImg.alt = alt || caption;
        }
        if (modalCaption) {
            modalCaption.textContent = caption || alt;
        }

        this.openModal('modal-lightbox');
    }

    seekToPoint(pointId) {
        const pt = this.points.find(p => p.id == pointId);
        if (!pt || !this.video) return;

        const targetSec = Number(pt.video_start_sec);

        // Update UI immediately regardless of video state
        this.updateActivePoint(pt);
        this.updateScrubber(targetSec);
        if (this.map) {
            this.map.updateBoatProgress(targetSec, this.totalDuration);
        }

        const doSeek = () => {
            this.video.currentTime = targetSec;
            this.video.play().catch(() => {});
        };

        // If video metadata not loaded yet, store pending seek and start load
        if (this.video.readyState < 1) {
            this._pendingSeek = targetSec;
            this.video.load();
            this.video.addEventListener('loadedmetadata', doSeek, { once: true });
        } else {
            doSeek();
        }
    }

    seekRelative(seconds) {
        if (!this.video) return;
        const newTime = Math.max(0, Math.min(this.totalDuration, this.video.currentTime + seconds));
        this.video.currentTime = newTime;
        this.updateScrubber(newTime);
        if (this.map) {
            this.map.updateBoatProgress(newTime, this.totalDuration);
        }
        // Start playing after a seek if video was paused
        if (this.video.paused) {
            this.video.play().catch(() => {});
        }
    }

    skipPoint(direction) {
        if (!this.currentPoint || this.points.length === 0) return;
        const curIdx = this.points.findIndex(p => p.id == this.currentPoint.id);
        const nextIdx = Math.max(0, Math.min(this.points.length - 1, curIdx + direction));
        this.seekToPoint(this.points[nextIdx].id);
    }

    togglePlay() {
        if (!this.video) return;
        if (this.video.paused) {
            this.video.play().catch(() => {});
        } else {
            this.video.pause();
        }
    }

    restartVideo() {
        if (!this.video) return;

        const startFromBeginning = () => {
            this.video.currentTime = 0;
            this.updateScrubber(0);
            if (this.map) {
                this.map.updateBoatProgress(0, this.totalDuration);
            }
            if (this.points.length > 0) {
                this.updateActivePoint(this.points[0]);
            }
            this.video.play().catch(error => {
                console.error('Kon de video niet vanaf het begin afspelen:', error);
            });
        };

        if (this.video.readyState < 1) {
            this._pendingSeek = 0;
            this.video.load();
            this.video.addEventListener('loadedmetadata', startFromBeginning, { once: true });
            return;
        }

        startFromBeginning();
    }

    setupFullscreenControls() {
        const card = document.getElementById('video-card');
        const button = document.getElementById('btn-fullscreen');
        if (!card || !this.video || !button) return;

        const updateFullscreenState = () => {
            const isFullscreen = document.fullscreenElement === card ||
                document.webkitFullscreenElement === card ||
                this.video.webkitDisplayingFullscreen;
            card.classList.toggle('is-fullscreen', Boolean(isFullscreen));
            button.setAttribute('aria-label', isFullscreen ? 'Volledig scherm verlaten' : 'Volledig scherm');
            button.setAttribute('title', isFullscreen ? 'Volledig scherm verlaten' : 'Volledig scherm');
        };

        button.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement === card || document.webkitFullscreenElement === card) {
                    if (document.exitFullscreen) {
                        await document.exitFullscreen();
                    } else if (typeof document.webkitExitFullscreen === 'function') {
                        document.webkitExitFullscreen();
                    }
                } else if (typeof card.requestFullscreen === 'function') {
                    await card.requestFullscreen();
                } else if (typeof this.video.webkitEnterFullscreen === 'function') {
                    this.video.webkitEnterFullscreen();
                } else {
                    console.error('Volledig scherm wordt niet ondersteund door deze browser.');
                }
            } catch (error) {
                console.error('Kon de video niet op volledig scherm openen:', error);
            }
        });

        document.addEventListener('fullscreenchange', updateFullscreenState);
        document.addEventListener('webkitfullscreenchange', updateFullscreenState);
        this.video.addEventListener('webkitbeginfullscreen', updateFullscreenState);
        this.video.addEventListener('webkitendfullscreen', updateFullscreenState);
        updateFullscreenState();
    }

    setupTouchGestures() {
        const card = document.getElementById('video-card');
        if (!card) return;

        let touchStartX = 0;
        let touchStartTime = 0;
        let gestureActive = false;

        card.addEventListener('touchstart', (e) => {
            this.resetIdleTimer();
            // Ignore if the touch started on the controls bar or scrubber
            const target = e.target;
            if (target.closest('.video-controls-bar')) return;

            if (e.touches.length === 1) {
                touchStartX = e.touches[0].clientX;
                touchStartTime = this.video ? this.video.currentTime : 0;
                gestureActive = true;
            }
        }, { passive: true });

        card.addEventListener('touchmove', (e) => {
            this.resetIdleTimer();
            if (!gestureActive || e.touches.length !== 1) return;
            if (e.target.closest('.video-controls-bar')) return;

            const diffX = e.touches[0].clientX - touchStartX;
            // Require at least 10px horizontal move before seeking (avoids accidental scrubs)
            if (Math.abs(diffX) < 10) return;

            if (this.video) {
                const seekTo = Math.max(0, Math.min(this.totalDuration, touchStartTime + (diffX / 8)));
                this.video.currentTime = seekTo;
                this.updateScrubber(seekTo);
            }
        }, { passive: true });

        card.addEventListener('touchend', () => {
            gestureActive = false;
        }, { passive: true });
    }

    setupEventListeners() {
        // Play / Pause Button
        const btnPlay = document.getElementById('btn-play');
        if (btnPlay) {
            btnPlay.addEventListener('click', () => {
                this.togglePlay();
            });
        }

        const btnRestart = document.getElementById('btn-restart');
        if (btnRestart) {
            btnRestart.addEventListener('click', () => {
                this.restartVideo();
            });
        }

        // Language Switcher (No emoji)
        const btnLang = document.getElementById('btn-lang');
        if (btnLang) {
            btnLang.addEventListener('click', () => {
                this.setLanguage(this.currentLang === 'nl' ? 'en' : 'nl');
            });
        }

        // Contrast Switcher (No emoji)
        const btnContrast = document.getElementById('btn-contrast');
        if (btnContrast) {
            btnContrast.addEventListener('click', () => {
                document.body.classList.toggle('high-contrast');
                const isHigh = document.body.classList.contains('high-contrast');
                btnContrast.setAttribute('aria-pressed', isHigh ? 'true' : 'false');
            });
        }

        // Map Mode Switcher (Street / Satellite 3D)
        document.querySelectorAll('.btn-map-mode').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.btn-map-mode').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                const mode = btn.dataset.mode;
                this.map.setLayer(mode);
            });
        });

        // Colofon Modal Button
        const btnColofon = document.getElementById('btn-colofon');
        if (btnColofon) {
            btnColofon.addEventListener('click', () => {
                this.openModal('modal-colofon');
            });
        }

        // Quiz Modal Button
        const btnQuiz = document.getElementById('btn-quiz');
        if (btnQuiz) {
            btnQuiz.addEventListener('click', () => {
                this.openModal('modal-quiz');
            });
        }

        // Close Modal Handlers
        document.querySelectorAll('[data-close-modal]').forEach(el => {
            el.addEventListener('click', () => {
                const modalId = el.closest('.modal-backdrop').id;
                this.closeModal(modalId);
            });
        });

        // Close on Escape Key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
            }
        });

        // User activity resets idle timer
        ['touchstart', 'mousedown', 'keydown', 'scroll'].forEach(evt => {
            window.addEventListener(evt, () => this.resetIdleTimer(), { passive: true });
        });
    }

    setLanguage(lang) {
        this.currentLang = lang;
        const btnLang = document.getElementById('btn-lang');
        if (btnLang) {
            btnLang.textContent = lang === 'nl' ? 'Taal: NL' : 'Lang: EN';
        }

        // Update labels
        document.querySelectorAll('[data-i18n-nl]').forEach(el => {
            el.textContent = lang === 'nl' ? el.dataset.i18nNl : el.dataset.i18nEn;
        });

        // Re-render current active point & minimap
        if (this.currentPoint) {
            this.updateActivePoint(this.currentPoint);
        }
        this.renderMinimap();
    }

    openModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.add('open');
            const focusTarget = modal.querySelector('button, [tabindex="0"]');
            if (focusTarget) focusTarget.focus();
        }
    }

    closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.remove('open');
        }
    }

    resetIdleTimer() {
        clearTimeout(this.idleTimer);
        this.idleTimer = setTimeout(() => {
            if (this.video && this.video.paused) {
                this.video.muted = true;
                this.video.play().catch(() => {});
            }
        }, 75000);
    }

    formatTime(sec) {
        const m = Math.floor(sec / 60);
        const s = Math.floor(sec % 60);
        return `${m}:${s < 10 ? '0' : ''}${s}`;
    }
}

// Global initialization
document.addEventListener('DOMContentLoaded', () => {
    window.huaApp = new HuaApp();
    window.huaApp.init();
});
