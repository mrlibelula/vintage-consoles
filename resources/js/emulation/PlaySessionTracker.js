const QUALIFY_SECONDS = 15
const IDLE_SECONDS = 60
const HEARTBEAT_MS = 30_000
const GUEST_TOKEN_KEY = 'vintage_guest_token'
const ALLOWED_SOURCES = new Set(['keyboard', 'pointer', 'gamepad', 'arcade'])

function uuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID()
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0
        const v = c === 'x' ? r : (r & 0x3) | 0x8
        return v.toString(16)
    })
}

function readGuestToken() {
    try {
        const existing = localStorage.getItem(GUEST_TOKEN_KEY)
        if (existing && /^[A-Za-z0-9_-]{8,64}$/.test(existing)) {
            return existing
        }
        const created = uuid().replace(/-/g, '')
        localStorage.setItem(GUEST_TOKEN_KEY, created)
        return created
    } catch {
        return null
    }
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
}

export class PlaySessionTracker {
    constructor(config = {}) {
        this.config = config
        this.playToken = uuid()
        this.guestToken = config.authenticated ? null : readGuestToken()
        this.emulator = config.emulator || 'emulatorjs'
        this.gameId = Number(config.gameId) || 0
        this.endpoints = config.endpoints || {}

        this.booted = false
        this.qualified = false
        this.activeSeconds = 0
        this.inputEvents = 0
        this.inputSources = new Set()
        this.lastInputAt = 0
        this.lastSyncedActive = 0
        this.flushing = false
        this.destroyed = false
        this.tickTimer = null
        this.heartbeatTimer = null

        this._onKeyDown = this.onKeyDown.bind(this)
        this._onPointer = this.onPointer.bind(this)
        this._onVisibility = this.onVisibility.bind(this)
        this._onPageHide = this.onPageHide.bind(this)
        this._onArcade = this.onArcadeMessage.bind(this)
        this._onGamepad = this.onGamepadPayload.bind(this)
    }

    start() {
        if (this.destroyed || !this.gameId || !this.endpoints.store) {
            return
        }

        window.addEventListener('keydown', this._onKeyDown, true)
        window.addEventListener('pointerdown', this._onPointer, true)
        window.addEventListener('touchstart', this._onPointer, { capture: true, passive: true })
        document.addEventListener('visibilitychange', this._onVisibility)
        window.addEventListener('pagehide', this._onPageHide)
        window.addEventListener('message', this._onArcade)
        window.addEventListener('vintage-play-input:gamepad', this._onGamepad)

        this.tickTimer = window.setInterval(() => this.tick(), 1000)
        this.heartbeatTimer = window.setInterval(() => this.maybeHeartbeat(), HEARTBEAT_MS)
    }

    markBooted() {
        if (this.booted || this.destroyed) {
            return
        }
        this.booted = true
        this.lastInputAt = Date.now()
        this.tryQualify()
    }

    destroy() {
        if (this.destroyed) {
            return
        }
        this.destroyed = true
        window.clearInterval(this.tickTimer)
        window.clearInterval(this.heartbeatTimer)
        window.removeEventListener('keydown', this._onKeyDown, true)
        window.removeEventListener('pointerdown', this._onPointer, true)
        window.removeEventListener('touchstart', this._onPointer, true)
        document.removeEventListener('visibilitychange', this._onVisibility)
        window.removeEventListener('pagehide', this._onPageHide)
        window.removeEventListener('message', this._onArcade)
        window.removeEventListener('vintage-play-input:gamepad', this._onGamepad)
    }

    tick() {
        if (!this.booted || this.destroyed) {
            return
        }
        if (document.visibilityState !== 'visible') {
            return
        }
        if (this.isPaused()) {
            return
        }
        if (!this.lastInputAt || (Date.now() - this.lastInputAt) > IDLE_SECONDS * 1000) {
            return
        }

        this.activeSeconds += 1
        this.tryQualify()
    }

    isPaused() {
        try {
            return Boolean(window.EJS_emulator?.paused)
        } catch {
            return false
        }
    }

    recordInput(source) {
        if (this.destroyed || !ALLOWED_SOURCES.has(source)) {
            return
        }
        this.inputEvents += 1
        this.inputSources.add(source)
        this.lastInputAt = Date.now()
        this.tryQualify()
    }

    onKeyDown(event) {
        if (event.repeat) {
            return
        }
        if (event.ctrlKey || event.metaKey || event.altKey) {
            return
        }

        const code = event.code || ''
        // Fullscreen / pause / save overlays are not gameplay input.
        if (code === 'KeyF' || code === 'KeyP') {
            return
        }

        const tag = event.target?.tagName
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
            return
        }
        if (event.target?.closest?.('[contenteditable="true"]')) {
            return
        }

        this.recordInput('keyboard')
    }

    onPointer(event) {
        const target = event.target
        if (!(target instanceof Element)) {
            return
        }
        if (!target.closest('#game, #dosbox, canvas')) {
            return
        }
        this.recordInput('pointer')
    }

    onArcadeMessage(event) {
        if (event.origin !== window.location.origin) {
            return
        }
        if (!event.data || event.data.type !== 'vintage-arcade-key') {
            return
        }
        if (!event.data.down) {
            return
        }
        this.recordInput('arcade')
    }

    onGamepadPayload() {
        this.recordInput('gamepad')
    }

    onVisibility() {
        if (document.visibilityState === 'hidden' && this.qualified) {
            void this.flush({ ended: false, keepalive: true })
        }
    }

    onPageHide() {
        if (this.qualified) {
            void this.flush({ ended: true, keepalive: true })
        }
    }

    tryQualify() {
        if (this.qualified || this.destroyed) {
            return
        }
        if (!this.booted) {
            return
        }
        if (this.inputEvents < 1) {
            return
        }
        if (this.activeSeconds < QUALIFY_SECONDS) {
            return
        }

        this.qualified = true
        void this.flush({ ended: false })
    }

    maybeHeartbeat() {
        if (!this.qualified || this.destroyed) {
            return
        }
        if (this.activeSeconds <= this.lastSyncedActive) {
            return
        }
        void this.flush({ ended: false })
    }

    payload(ended) {
        return {
            play_token: this.playToken,
            game_id: this.gameId,
            emulator: this.emulator,
            active_seconds: this.activeSeconds,
            input_events: this.inputEvents,
            input_sources: Array.from(this.inputSources),
            guest_token: this.guestToken,
            started_at: this.config.startedAt || undefined,
            ended: Boolean(ended),
        }
    }

    async flush({ ended = false, keepalive = false } = {}) {
        if (!this.qualified || this.destroyed || this.flushing) {
            return
        }

        this.flushing = true
        const body = this.payload(ended)
        const url = this.lastSyncedActive > 0 && this.endpoints.heartbeat
            ? this.endpoints.heartbeat.replace('__PLAY_TOKEN__', encodeURIComponent(this.playToken))
            : this.endpoints.store

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify(body),
                keepalive: Boolean(keepalive),
            })

            if (response.ok) {
                const data = await response.json().catch(() => null)
                if (data?.play_token && typeof data.play_token === 'string') {
                    this.playToken = data.play_token
                }
                this.lastSyncedActive = this.activeSeconds
            }
        } catch (error) {
            console.warn('[Vintage] play telemetry flush failed', error)
        } finally {
            this.flushing = false
        }
    }
}

export function startPlaySessionTracker(config = {}) {
    const tracker = new PlaySessionTracker(config)
    tracker.start()
    return tracker
}
