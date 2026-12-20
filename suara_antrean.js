/**
 * Helper Terpadu Suara Pemanggilan Antrean Klinik (Logat Bahasa Indonesia, 3x Pengulangan)
 * Digunakan oleh Monitor TV, Dashboard Admin, Pengumuman Antrean, Loket Petugas, dan Ruang Dokter.
 */
(function (global) {
    let cachedIdVoice = null;
    let speechSessionToken = 0;
    let repeatTimer = null;
    let fallbackEndTimer = null;
    const MAX_REPEAT = 3;

    function loadIndonesianVoice() {
        if (!('speechSynthesis' in global)) return null;
        const voices = global.speechSynthesis.getVoices() || [];
        if (!voices.length) return null;

        const idVoices = voices.filter(v => {
            const lang = (v.lang || '').toLowerCase().replace('_', '-');
            const name = (v.name || '').toLowerCase();
            return (
                lang === 'id-id' ||
                lang.startsWith('id-') ||
                lang === 'id' ||
                name.includes('indonesia') ||
                name.includes('gadis') ||
                name.includes('ardi') ||
                name.includes('damayanti')
            );
        });

        if (idVoices.length > 0) {
            const preferred = idVoices.find(v => {
                const name = (v.name || '').toLowerCase();
                return (
                    name.includes('google') ||
                    name.includes('gadis') ||
                    name.includes('ardi') ||
                    name.includes('natural')
                );
            });
            cachedIdVoice = preferred || idVoices[0];
            return cachedIdVoice;
        }
        return null;
    }

    if ('speechSynthesis' in global) {
        loadIndonesianVoice();
        if (typeof global.speechSynthesis.addEventListener === 'function') {
            global.speechSynthesis.addEventListener('voiceschanged', loadIndonesianVoice);
        } else {
            global.speechSynthesis.onvoiceschanged = loadIndonesianVoice;
        }
    }

    function formatNomorUntukSuara(nomor) {
        const angkaMap = {
            '0': 'nol', '1': 'satu', '2': 'dua', '3': 'tiga', '4': 'empat',
            '5': 'lima', '6': 'enam', '7': 'tujuh', '8': 'delapan', '9': 'sembilan'
        };
        const parts = String(nomor || '').trim().toUpperCase().split('');
        const out = [];
        for (const ch of parts) {
            if (ch === '-' || ch === ' ') {
                continue;
            } else if (angkaMap[ch] !== undefined) {
                out.push(angkaMap[ch]);
            } else {
                out.push(ch);
            }
        }
        return out.join(', ');
    }

    function playClinicChime() {
        try {
            const AudioCtx = global.AudioContext || global.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const notes = [659.25, 880.0];
            notes.forEach((freq, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.value = freq;
                const start = ctx.currentTime + idx * 0.18;
                gain.gain.setValueAtTime(0.001, start);
                gain.gain.exponentialRampToValueAtTime(0.12, start + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, start + 0.35);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(start);
                osc.stop(start + 0.36);
            });
            setTimeout(() => ctx.close().catch(() => {}), 1000);
        } catch (e) {}
    }

    function stop() {
        speechSessionToken++;
        if (repeatTimer) { clearTimeout(repeatTimer); repeatTimer = null; }
        if (fallbackEndTimer) { clearTimeout(fallbackEndTimer); fallbackEndTimer = null; }
        if ('speechSynthesis' in global) {
            global.speechSynthesis.cancel();
        }
    }

    function speak(nomor, loket, options) {
        const opts = options || {};
        const repeatCount = Number.isInteger(opts.repeatCount) ? opts.repeatCount : MAX_REPEAT;
        const isTest = !!opts.isTest;

        if (!('speechSynthesis' in global)) {
            if (typeof opts.onDone === 'function') opts.onDone();
            return;
        }

        stop();
        const myToken = speechSessionToken;
        const loketIndonesia = String(loket || 'Ruangan Pemeriksaan').replace(/\bdrg\.?/gi, 'dokter gigi');
        const text = isTest
            ? 'Tes suara monitor antrean Praktek Mandiri dokter gigi Azwari, logat Indonesia aktif.'
            : `Nomor antrean, ${formatNomorUntukSuara(nomor)}, silakan menuju ke, ${loketIndonesia}`;

        const idVoice = cachedIdVoice || loadIndonesianVoice();
        playClinicChime();

        function playAttempt(attempt) {
            if (myToken !== speechSessionToken) return;
            if (typeof opts.onAttempt === 'function') {
                opts.onAttempt(attempt, repeatCount);
            }

            const utterance = new SpeechSynthesisUtterance(text);
            utterance.lang = 'id-ID';
            utterance.rate = 0.88;
            utterance.pitch = 1.02;
            utterance.volume = 1.0;
            if (idVoice) {
                utterance.voice = idVoice;
            }
            global._klinikActiveUtterance = utterance;

            let finished = false;
            function handleDone() {
                if (finished) return;
                finished = true;
                if (fallbackEndTimer) { clearTimeout(fallbackEndTimer); fallbackEndTimer = null; }
                if (myToken !== speechSessionToken) return;

                if (attempt < repeatCount) {
                    repeatTimer = setTimeout(() => playAttempt(attempt + 1), 750);
                } else if (typeof opts.onDone === 'function') {
                    opts.onDone();
                }
            }

            utterance.onend = handleDone;
            utterance.onerror = function (e) {
                if (e && (e.error === 'not-allowed' || e.error === 'audio-busy') && typeof opts.onBlocked === 'function') {
                    opts.onBlocked(e);
                }
                handleDone();
            };

            fallbackEndTimer = setTimeout(handleDone, 8500);
            global.speechSynthesis.speak(utterance);
        }

        repeatTimer = setTimeout(() => playAttempt(1), 420);
    }

    global.KlinikVoice = {
        MAX_REPEAT: MAX_REPEAT,
        loadIndonesianVoice: loadIndonesianVoice,
        formatNomorUntukSuara: formatNomorUntukSuara,
        speak: speak,
        stop: stop
    };
})(window);
