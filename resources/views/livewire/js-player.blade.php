<div>
    <!-- EmulatorJS Loader Overlay - Rose themed with game info -->
    <div id="emulatorjs-loader" style="
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: #000000;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        z-index: 999999;
        color: white;
        font-family: system-ui, -apple-system, sans-serif;
        margin: 0;
        padding: 16px;
    ">
        <!-- Rose Spinner -->
        <div id="emulatorjs-spinner" style="
            width: 48px;
            height: 48px;
            border: 4px solid rgba(255, 255, 255, 0.2);
            border-top: 4px solid #e60012;
            border-radius: 50%;
            animation: emulatorjsSpin 1s linear infinite;
            margin-bottom: 16px;
        "></div>
        <!-- Loading Text -->
        <div id="emulatorjs-title" style="
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 8px;
            text-align: center;
            line-height: 1.25;
            padding: 0 8px;
            max-width: 320px;
            word-wrap: break-word;
            overflow-wrap: break-word;
            hyphens: auto;
        ">Loading {{ $title }}</div>
        <div style="
            font-size: 12px;
            opacity: 0.7;
            text-align: center;
            line-height: 1.25;
            padding: 0 8px;
        ">Please wait while the ROM loads...</div>
    </div>

    <div id="game"></div>
    
    @push('styles')
    <style>
        #game {
            width: 100vw;
            height: 100vh;
            overflow: hidden;
            background: #000000;
        }

        #game iframe,
        #game canvas {
            display: block;
            max-width: 100%;
            max-height: 100%;
        }

        /* Hide EmulatorJS virtual-gamepad hamburger (top-right in player). Site nav stays in parent. */
        #game .ejs_virtualGamepad_open {
            display: none !important;
        }

        @keyframes emulatorjsSpin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive design for EmulatorJS loader */
        @media (min-width: 640px) {
            #emulatorjs-spinner {
                width: 64px !important;
                height: 64px !important;
                margin-bottom: 24px !important;
            }
            #emulatorjs-title {
                font-size: 20px !important;
                max-width: 384px !important;
            }
            #emulatorjs-loader div:last-child {
                font-size: 14px !important;
            }
        }

        @media (min-width: 768px) {
            #emulatorjs-loader {
                padding: 32px !important;
            }
            #emulatorjs-title {
                font-size: 24px !important;
                max-width: 448px !important;
            }
        }
    </style>
    @endpush
    
    @push('scripts')
    <script>
        // Keep the console readable during production testing.
        // We only suppress known-noisy, non-actionable EmulatorJS warnings.
        (function () {
            const suppressedPrefixes = [
                'Translation not found for ',
                'The resource ',
            ];

            const shouldSuppress = args => {
                const first = args?.[0];
                if (typeof first !== 'string') {
                    return false;
                }
                return suppressedPrefixes.some(prefix => first.startsWith(prefix));
            };

            const wrap = (method) => {
                const original = console[method]?.bind(console);
                if (!original) {
                    return;
                }
                console[method] = (...args) => {
                    if (shouldSuppress(args)) {
                        return;
                    }
                    return original(...args);
                };
            };

            wrap('warn');
            wrap('log');
            wrap('info');
        })();

        // Hide EmulatorJS loader function
        function hideEmulatorJSLoader() {
            const loader = document.getElementById('emulatorjs-loader');
            if (loader) {
                loader.style.opacity = '0';
                loader.style.transition = 'opacity 0.5s ease-out';
                setTimeout(() => {
                    loader.style.display = 'none';
                }, 500);
            }
        }

        // Verification: confirm cross-origin isolation before the emulator starts.
        // SharedArrayBuffer is required for EmulatorJS threaded WASM cores.
        console.log('[Vintage] crossOriginIsolated:', window.crossOriginIsolated);
        console.log('[Vintage] SharedArrayBuffer available:', typeof SharedArrayBuffer !== 'undefined');

        // Fullscreen on the document root so loadState / DOM changes inside #game cannot end API fullscreen.
        window.__vintageStableFullscreenRoot = document.documentElement;

        EJS_player = "#game";
        EJS_core = "{{ $short_name }}";
        EJS_gameName = "{{ $title }}";
        // EJS_AdUrl = "https://libe.dev";
        EJS_color = "#e60012";
        EJS_startOnLoaded = true;
        // Avoid WASM pthread-related instability when loading states repeatedly.
        // Keep threads enabled for cores that require it (e.g. PSP).
        EJS_threads = @json($short_name === 'psp');
        EJS_pathtodata = "https://cdn.emulatorjs.org/4.2.3/data/";
        EJS_gameUrl = "{{ $game_url }}";
        EJS_gameID = "{{ $game_id }}";

        // Fix 3: Log the resolved core so any dev/prod mismatch is immediately visible.
        console.log('[Vintage] EJS_core:', EJS_core);

        window.VintageSaveStateConfig = @json($save_state_config);
        window.VintagePlayTelemetryConfig = @json($play_telemetry_config);
        window.VintagePlayTelemetry?.boot?.();
        let emulatorJsLoaderStarted = false;

        // Fix 5: IndexedDB reset helper — clear EmulatorJS internal save storage.
        // Call window.vintageResetEmulatorStorage() in the console if a game gets
        // stuck on a corrupted internal save state.
        window.vintageResetEmulatorStorage = function () {
            const dbs = ['EmulatorJS', '/data/saves'];
            dbs.forEach(name => {
                const req = indexedDB.deleteDatabase(name);
                req.onsuccess = () => console.log('[Vintage] Deleted IndexedDB:', name);
                req.onerror   = () => console.warn('[Vintage] Could not delete IndexedDB:', name);
                req.onblocked = () => console.warn('[Vintage] IndexedDB delete blocked (close other tabs):', name);
            });
            console.log('[Vintage] IndexedDB reset requested. Reload the page after this completes.');
        };

        const loadEmulatorJsScript = () => {
            if (emulatorJsLoaderStarted) {
                return;
            }

            emulatorJsLoaderStarted = true;
            const script = document.createElement('script');
            // Pin to an exact EmulatorJS release to avoid the browser mixing cached
            // assets from different versions (a common cause of loadState crashes).
            script.src = "https://cdn.emulatorjs.org/4.2.3/data/loader.js?v=4.2.3";
            document.body.appendChild(script);
        };

        const startEmulatorJsSaveStates = () => {
            if (!window.VintageSaveStateManager || window.VintageEmulatorSaveStates) {
                return;
            }

            window.VintageEmulatorSaveStates = new window.VintageSaveStateManager(window.VintageSaveStateConfig, {
                async captureState() {
                    // Serialize captures so concurrent F2 presses cannot race the core.
                    window.__vintageSaveStateQueue = (window.__vintageSaveStateQueue || Promise.resolve()).then(async () => {
                        const ejs = window.EJS_emulator;
                        const getState = ejs?.gameManager?.getState;
                        if (typeof getState !== 'function') {
                            throw new Error('Emulator getState not ready.');
                        }

                        const wasPaused = Boolean(ejs.paused);
                        let wePaused = false;

                        try {
                            // Pause before serializing: reading a live SNES/heavy core races the
                            // WASM heap and yields torn .state buffers that still hash cleanly
                            // but never load (RomM / EmulatorJS known failure mode).
                            if (!wasPaused && typeof ejs.pause === 'function') {
                                ejs.pause();
                                wePaused = true;
                                await new Promise(resolve => setTimeout(resolve, 50));
                            }

                            const state = getState.call(ejs.gameManager);
                            const resolved = state instanceof Promise ? await state : state;

                            // Own a private copy immediately — do not keep a live WASM heap view.
                            let bytes;
                            if (resolved instanceof Uint8Array) {
                                bytes = resolved.slice();
                            } else if (resolved instanceof ArrayBuffer) {
                                bytes = new Uint8Array(resolved).slice();
                            } else {
                                bytes = new Uint8Array(resolved || []).slice();
                            }

                            if (bytes.byteLength < 64) {
                                throw new Error('Captured save state is empty or too small.');
                            }

                            return bytes;
                        } finally {
                            if (wePaused && typeof ejs.play === 'function') {
                                ejs.play();
                            } else if (wePaused && typeof ejs.pause === 'function' && ejs.paused && typeof ejs.togglePlaying === 'function') {
                                // Fallback if play() is unavailable.
                                ejs.togglePlaying();
                            }
                        }
                    });

                    return window.__vintageSaveStateQueue;
                },
                async restoreState(bytes) {
                    // Serialize restore requests; EmulatorJS cores can crash if loadState is re-entered.
                    window.__vintageLoadStateQueue = (window.__vintageLoadStateQueue || Promise.resolve()).then(async () => {
                        const waitUntilReady = async () => {
                            const start = Date.now();
                            while (Date.now() - start < 15000) {
                                const fn = window.EJS_emulator?.gameManager?.loadState;
                                if (typeof fn === 'function') {
                                    return;
                                }
                                await new Promise(resolve => setTimeout(resolve, 50));
                            }
                            throw new Error('Emulator loadState not ready.');
                        };

                        const normalizeBytes = (value) => {
                            if (value instanceof Uint8Array) {
                                // Copy into a fresh buffer so the core never sees a view that might be mutated elsewhere.
                                return value.slice();
                            }
                            if (value instanceof ArrayBuffer) {
                                return new Uint8Array(value).slice();
                            }
                            return new Uint8Array(value || []).slice();
                        };

                        const ejs = window.EJS_emulator;
                        const wasPaused = Boolean(ejs?.paused);
                        let wePaused = false;

                        try {
                            await waitUntilReady();

                            // Pause briefly so loadState is not applied mid-frame on heavy cores.
                            if (ejs && !wasPaused && typeof ejs.pause === 'function') {
                                ejs.pause();
                                wePaused = true;
                                await new Promise(resolve => setTimeout(resolve, 50));
                            }

                            const safeBytes = normalizeBytes(bytes);
                            const result = ejs?.gameManager?.loadState?.(safeBytes);
                            if (result instanceof Promise) {
                                await result;
                            }
                        } catch (err) {
                            console.error('[Vintage] loadState failed:', err);
                            throw err;
                        } finally {
                            if (wePaused && typeof ejs?.play === 'function') {
                                ejs.play();
                            } else if (wePaused && ejs?.paused && typeof ejs.togglePlaying === 'function') {
                                ejs.togglePlaying();
                            }
                        }
                    });

                    return window.__vintageLoadStateQueue;
                },
            });
            // Boot the emulator immediately; don't couple startup to the save-state UI.
            loadEmulatorJsScript();
            window.VintageEmulatorSaveStates.init().catch(error => console.warn('Save states failed to init.', error));
        };

        const startEmulatorJsGamepad = () => {
            window.VintagePlayerGamepad.start({
                adapter: 'emulatorjs',
                target: '#game',
            });
        };

        if (window.VintagePlayerGamepad) {
            startEmulatorJsGamepad();
        } else {
            window.addEventListener('vintage-gamepad:ready', startEmulatorJsGamepad, { once: true });
        }

        if (window.VintageSaveStateManager) {
            startEmulatorJsSaveStates();
        } else {
            window.addEventListener('vintage-save-state:ready', startEmulatorJsSaveStates, { once: true });
        }
        
        // Callback when emulator is ready and game starts
        EJS_onGameStart = function() {
            hideEmulatorJSLoader();
            window.VintagePlayTelemetry?.markBooted?.();
        };
        
        // Fallback: Hide loader after emulator is ready (in case onGameStart doesn't fire)
        EJS_ready = function() {
            // Set a timeout to hide loader if game doesn't start within 10 seconds
            setTimeout(() => {
                hideEmulatorJSLoader();
            }, 10000);
        };

        // Fallback timeout to hide loader after 20 seconds
        setTimeout(() => {
            const loader = document.getElementById('emulatorjs-loader');
            if (loader && loader.style.display !== 'none') {
                hideEmulatorJSLoader();
            }
        }, 20000);
    </script>
    {{-- it stays always ON in SPA mode --}}
    {{-- Loaded dynamically after server-backed control settings are restored. --}}
    {{-- <script src="https://cdn.jsdelivr.net/gh/EmulatorJS/EmulatorJS@latest/data/loader.js"></script> --}}
    
    {{-- doesn't work on SPA, only full page reload --}}
    {{-- <script src="https://www.emulatorjs.com/loader.js"></script> --}}
    @endpush
</div>