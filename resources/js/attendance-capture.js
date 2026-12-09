import { formatWibDateTime, formatWibLongDate, formatWibTime } from './wib-clock';
import { createFaceDetector } from './face-detector';

const EARTH_RADIUS_METERS = 6371000;
const MAX_GPS_ACCURACY_METERS = 100;
const TARGET_MAX_WEBP_BYTES = 160 * 1024;
const MAX_CAPTURE_LONGEST_EDGE = 1080;

function toRad(degrees) {
    return (degrees * Math.PI) / 180;
}

function haversineDistanceMeters(lat1, lng1, lat2, lng2) {
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));

    return Math.round(EARTH_RADIUS_METERS * c);
}

function canvasToBlob(canvas, mimeType, quality) {
    return new Promise((resolve) => {
        try {
            canvas.toBlob((blob) => resolve(blob), mimeType, quality);
        } catch {
            resolve(null);
        }
    });
}

function loadImageSafe(url) {
    if (!url) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img.naturalWidth > 0 ? img : null);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

function drawRoundedRectPath(ctx, x, y, width, height, radius) {
    ctx.beginPath();
    if (typeof ctx.roundRect === 'function') {
        ctx.roundRect(x, y, width, height, radius);
    } else {
        ctx.rect(x, y, width, height);
    }
}

function register(Alpine) {
    Alpine.data('attendanceCapture', (config) => ({
        sessionState: config.mode,
        selectedAction: null,
        hasOpenSession: Boolean(config.hasOpenSession),
        clockInCount: Number(config.clockInCount) || 0,
        employeeName: config.employeeName,
        employeeCode: config.employeeCode,
        employeeDivision: config.employeeDivision || '',
        isFlexibleLocation: Boolean(config.isFlexibleLocation),
        isDynamicShift: Boolean(config.isDynamicShift),
        shiftOptions: Array.isArray(config.shiftOptions) ? config.shiftOptions : [],
        selectedShiftId: config.selectedShiftId ? Number(config.selectedShiftId) : null,
        activeShiftName: config.activeShiftName || null,
        activeShiftRange: config.activeShiftRange || null,
        activeShiftIsNight: Boolean(config.activeShiftIsNight),
        activeWorkDateLabel: config.activeWorkDateLabel || '',
        minClockOutTimestampMs: config.minClockOutTimestampMs ? Number(config.minClockOutTimestampMs) : null,
        minClockOutLabel: config.minClockOutLabel || null,
        hasMidnightDivision: Boolean(config.hasMidnightDivision),
        midnightTargets: config.midnightTargets || null,
        midnightCheckpoints: config.midnightCheckpoints || null,
        activeClockInAt: config.activeClockInAt || null,
        activeClockOutAt: config.activeClockOutAt || null,
        activeClockOutOfficeName: config.activeClockOutOfficeName || null,
        offices: Array.isArray(config.offices) && config.offices.length > 0
            ? config.offices
            : (config.office ? [config.office] : []),
        office: config.office,
        officeEvaluations: [],
        clockInUrl: config.clockInUrl,
        clockOutUrl: config.clockOutUrl,
        midnightCheckUrl: config.midnightCheckUrl || null,
        csrfToken: config.csrfToken,
        brandLogoUrl: config.brandLogoUrl || null,
        brandLogoFallbackUrl: config.brandLogoFallbackUrl || null,
        brandLogoImage: null,
        faceModelUrl: config.faceModelUrl || '/models/face-api',

        serverMs: Number(config.serverTimestampMs) || Date.now(),
        clockTimer: null,

        cameraOpen: false,
        facingMode: 'user',
        hasMultipleCameras: false,
        switchingCamera: false,
        stream: null,
        cameraStatus: 'idle',
        cameraError: null,

        faceDetector: null,
        faceDetectorStatus: 'idle',
        faceDetectorEngine: null,
        faceDetected: false,
        faceCount: 0,
        faceWarningAcknowledged: false,
        faceLoopTimer: null,
        faceLoopSessionId: 0,

        zoomSupported: false,
        zoomMin: 1,
        zoomMax: 1,
        zoomStep: 0.1,
        zoomValue: 1,

        gpsStatus: 'idle',
        gpsError: null,
        latitude: null,
        longitude: null,
        accuracy: null,
        distanceMeters: null,

        submitting: false,
        submitError: null,
        submitSuccess: null,
        lastPhotoPreviewUrl: null,
        lastPhotoSizeKb: null,
        lastPhotoFormatLabel: 'WebP',
        lastResponseData: null,

        init() {
            this.clockTimer = window.setInterval(() => {
                this.serverMs += 1000;
            }, 1000);

            // Start GPS lookup and preload brand logo without requesting camera permission until user picks an action.
            this.refreshLocation();
            this.preloadBrandLogo();
            this.detectCameraDevices();

            const cleanup = () => this.stopCamera();
            window.addEventListener('beforeunload', cleanup);
            window.addEventListener('pagehide', cleanup);
        },

        destroy() {
            if (this.clockTimer) {
                window.clearInterval(this.clockTimer);
            }
            this.closeCamera();
            if (this.lastPhotoPreviewUrl) {
                URL.revokeObjectURL(this.lastPhotoPreviewUrl);
            }
        },

        async preloadBrandLogo() {
            let img = await loadImageSafe(this.brandLogoUrl);
            if (!img && this.brandLogoFallbackUrl) {
                img = await loadImageSafe(this.brandLogoFallbackUrl);
            }
            this.brandLogoImage = img;
        },

        async detectCameraDevices() {
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') {
                return;
            }

            try {
                const devices = await navigator.mediaDevices.enumerateDevices();
                const videoInputs = devices.filter((device) => device.kind === 'videoinput');
                this.hasMultipleCameras = videoInputs.length > 1;
            } catch {
                this.hasMultipleCameras = false;
            }
        },

        get mode() {
            return this.selectedAction || this.sessionState;
        },

        get canSwitchCamera() {
            return this.hasMultipleCameras || (typeof window !== 'undefined' && 'ontouchstart' in window);
        },

        get formattedServerTime() {
            return formatWibTime(this.serverMs);
        },

        get formattedServerDate() {
            return formatWibLongDate(this.serverMs);
        },

        get formattedZoomLabel() {
            return `${Number(this.zoomValue || 1).toFixed(1)}x`;
        },

        get faceStatusLabel() {
            if (this.facingMode !== 'user') {
                return 'Kamera belakang aktif';
            }
            if (this.faceDetectorStatus === 'loading') {
                return 'Menyiapkan deteksi wajah...';
            }
            if (this.faceDetectorStatus === 'fallback') {
                return 'Deteksi wajah tidak didukung browser ini (mode standar)';
            }
            if (this.faceDetectorStatus === 'ready') {
                return this.faceDetected
                    ? (this.faceCount > 1 ? `Wajah terdeteksi (${this.faceCount})` : 'Wajah terdeteksi')
                    : 'Arahkan wajah ke kamera';
            }
            return 'Arahkan wajah ke kamera';
        },

        get withinRadius() {
            if (!this.office || this.distanceMeters === null) {
                return false;
            }
            return this.distanceMeters <= Number(this.office.radiusMeters);
        },

        get cameraSubmitHint() {
            if (this.submitting || this.canSubmit) {
                return null;
            }
            if (this.cameraStatus !== 'ready') {
                return 'Menunggu kamera aktif...';
            }
            if (this.gpsStatus === 'loading' || this.gpsStatus === 'idle') {
                return 'Mengunci koordinat GPS...';
            }
            if (this.gpsStatus === 'rejected' || this.gpsStatus === 'error') {
                return this.gpsError || 'GPS belum valid. Tutup kamera lalu tekan Perbarui GPS.';
            }
            if (!this.locationAllowed) {
                return this.offices.length > 1
                    ? 'Posisi Anda berada di luar radius semua lokasi kantor yang diizinkan.'
                    : `Posisi Anda di luar radius ${this.office?.name || 'kantor'}.`;
            }
            if (this.selectedAction === 'clock_out' && !this.canSelectClockOut) {
                return `Belum waktunya pulang (dibuka mulai ${this.minClockOutLabel} WIB).`;
            }
            return 'Pastikan kamera dan GPS siap sebelum mengambil foto.';
        },

        officeEvaluationById(officeId) {
            return this.officeEvaluations.find((item) => Number(item.id) === Number(officeId)) || null;
        },

        get selectedShift() {
            if (!this.shiftOptions.length) {
                return null;
            }
            return (
                this.shiftOptions.find((option) => Number(option.id) === Number(this.selectedShiftId)) ||
                this.shiftOptions.find((option) => option.recommended) ||
                this.shiftOptions[0]
            );
        },

        get isBeforeMinClockOut() {
            return (
                this.hasOpenSession &&
                this.minClockOutTimestampMs !== null &&
                this.serverMs < this.minClockOutTimestampMs
            );
        },

        get canSelectClockOut() {
            return this.hasOpenSession && !this.isBeforeMinClockOut;
        },

        get isSelectedShiftNight() {
            if (this.isDynamicShift && this.selectedShift) {
                return Boolean(
                    this.selectedShift.is_night ||
                        this.selectedShift.is_overnight ||
                        /(malam|night)/i.test(String(this.selectedShift.name || ''))
                );
            }
            return this.activeShiftIsNight;
        },

        get nightShiftOption() {
            if (!this.shiftOptions.length) {
                return null;
            }
            return (
                this.shiftOptions.find((option) =>
                    Boolean(
                        option.is_night ||
                            option.is_overnight ||
                            /(malam|night)/i.test(String(option.name || ''))
                    )
                ) || null
            );
        },

        selectNightShift() {
            const night = this.nightShiftOption;
            if (night && !this.submitting) {
                this.selectedShiftId = Number(night.id);
                if (this.hasOpenSession && this.selectedAction !== 'clock_in') {
                    this.selectedAction = 'clock_in';
                }
            }
        },

        get showMidnightSlots() {
            if (this.midnightCheckpoints?.eligible) {
                return true;
            }
            return this.hasMidnightDivision && !this.hasOpenSession && this.isSelectedShiftNight;
        },

        midnightSlot(slot) {
            const slots = this.midnightCheckpoints?.slots;
            if (!slots) {
                return null;
            }
            return slots[slot] || slots[String(slot)] || null;
        },

        midnightTargetTime(slot) {
            const slotInfo = this.midnightSlot(slot);
            if (slotInfo?.target_time) {
                return slotInfo.target_time;
            }
            if (this.midnightTargets) {
                return this.midnightTargets[slot] || this.midnightTargets[String(slot)] || '';
            }
            return '';
        },

        isMidnightRecorded(slot) {
            return Boolean(this.midnightSlot(slot)?.recorded_at);
        },

        isMidnightBeforeOpen(slot) {
            const slotInfo = this.midnightSlot(slot);
            return Boolean(
                this.hasOpenSession &&
                    slotInfo &&
                    !slotInfo.recorded_at &&
                    this.serverMs < Number(slotInfo.open_from_ms)
            );
        },

        isMidnightExpired(slot) {
            const slotInfo = this.midnightSlot(slot);
            return Boolean(
                this.hasOpenSession &&
                    slotInfo &&
                    !slotInfo.recorded_at &&
                    this.serverMs > Number(slotInfo.close_at_ms)
            );
        },

        canSelectMidnight(slot) {
            const slotInfo = this.midnightSlot(slot);
            return Boolean(
                this.hasOpenSession &&
                    this.midnightCheckpoints?.eligible &&
                    slotInfo &&
                    !slotInfo.recorded_at &&
                    this.serverMs >= Number(slotInfo.open_from_ms) &&
                    this.serverMs <= Number(slotInfo.close_at_ms)
            );
        },

        midnightSlotBadge(slot) {
            const actionKey = `midnight_${slot}`;
            const slotInfo = this.midnightSlot(slot);
            if (this.selectedAction === actionKey) {
                return 'Dipilih';
            }
            if (slotInfo?.recorded_at) {
                return `Sudah Diisi ${String(slotInfo.recorded_at).slice(0, 5)}`;
            }
            if (!this.hasOpenSession || !this.midnightCheckpoints?.eligible) {
                return 'Belum Masuk';
            }
            if (this.isMidnightBeforeOpen(slot)) {
                return `Dibuka ${slotInfo.open_from_label}`;
            }
            if (this.isMidnightExpired(slot)) {
                return 'Ditutup';
            }
            return 'Tersedia';
        },

        midnightSlotDescription(slot) {
            const slotInfo = this.midnightSlot(slot);
            const target = this.midnightTargetTime(slot);
            if (slotInfo?.recorded_at) {
                const late = Number(slotInfo.late_minutes || 0);
                if (late > 0) {
                    return `Tercatat pukul ${slotInfo.recorded_at} WIB (+${late} menit dari target ${target} WIB, Bebas Denda Rp 0).`;
                }
                return `Tercatat pukul ${slotInfo.recorded_at} WIB (Target ${target} WIB, Shift Malam Bebas Telat & Denda).`;
            }
            if (!this.hasOpenSession || !this.midnightCheckpoints?.eligible) {
                return `Lakukan Absen Masuk Shift Malam terlebih dahulu. Target pukul ${target} WIB (Bebas Denda).`;
            }
            if (this.isMidnightBeforeOpen(slot)) {
                return `Checkpoint ${slot} (target ${target} WIB) dibuka mulai pukul ${slotInfo.open_from_label} WIB. Bebas denda jika lewat target.`;
            }
            if (this.isMidnightExpired(slot)) {
                return `Batas waktu pengisian Checkpoint ${slot} untuk sesi Shift Malam ini telah berakhir.`;
            }
            return `Checkpoint ${slot} aktif (target ${target} WIB). Wajib selfie dan GPS kantor, bebas denda keterlambatan.`;
        },

        get locationAllowed() {
            if (this.gpsStatus !== 'ready') {
                return false;
            }
            return this.withinRadius || this.isFlexibleLocation;
        },

        get canOpenCamera() {
            if (!this.selectedAction || this.submitting) {
                return false;
            }
            if (this.selectedAction === 'clock_out' && !this.canSelectClockOut) {
                return false;
            }
            if (this.selectedAction === 'midnight_1' && !this.canSelectMidnight(1)) {
                return false;
            }
            if (this.selectedAction === 'midnight_2' && !this.canSelectMidnight(2)) {
                return false;
            }
            return true;
        },

        get canSubmit() {
            if (!this.cameraOpen || !this.selectedAction || this.submitting) {
                return false;
            }
            if (this.selectedAction === 'clock_out' && !this.canSelectClockOut) {
                return false;
            }
            if (this.selectedAction === 'midnight_1' && !this.canSelectMidnight(1)) {
                return false;
            }
            if (this.selectedAction === 'midnight_2' && !this.canSelectMidnight(2)) {
                return false;
            }
            return (
                this.cameraStatus === 'ready' &&
                this.gpsStatus === 'ready' &&
                this.accuracy !== null &&
                this.accuracy <= MAX_GPS_ACCURACY_METERS &&
                this.locationAllowed
            );
        },

        get activeActionTitle() {
            if (this.selectedAction === 'clock_out') {
                return 'Absen Pulang (Clock-Out)';
            }
            if (this.selectedAction === 'midnight_1') {
                return `Absen Tengah Malam 1 (${this.midnightTargetTime(1)} WIB)`;
            }
            if (this.selectedAction === 'midnight_2') {
                return `Absen Tengah Malam 2 (${this.midnightTargetTime(2)} WIB)`;
            }
            return this.clockInCount > 0 ? 'Absen Masuk Ulang (Clock-In)' : 'Absen Masuk (Clock-In)';
        },

        get openCameraButtonLabel() {
            if (this.selectedAction === 'clock_in') {
                return this.clockInCount > 0
                    ? 'Buka Kamera Layar Penuh (Absen Masuk Ulang)'
                    : 'Buka Kamera Layar Penuh (Absen Masuk)';
            }
            if (this.selectedAction === 'midnight_1') {
                return `Buka Kamera Layar Penuh (Tengah Malam 1 - ${this.midnightTargetTime(1)} WIB)`;
            }
            if (this.selectedAction === 'midnight_2') {
                return `Buka Kamera Layar Penuh (Tengah Malam 2 - ${this.midnightTargetTime(2)} WIB)`;
            }
            if (this.selectedAction === 'clock_out') {
                return 'Buka Kamera Layar Penuh (Absen Pulang)';
            }
            return this.showMidnightSlots
                ? 'Pilih Jenis Absen Shift Malam Terlebih Dahulu'
                : 'Pilih Absen Masuk atau Absen Pulang Terlebih Dahulu';
        },

        get activeActionShiftLabel() {
            if (this.selectedAction === 'clock_in' && this.isDynamicShift && this.selectedShift) {
                return `Shift ${this.selectedShift.name} (${this.selectedShift.time_range})`;
            }
            if (this.activeShiftName) {
                return this.activeShiftRange
                    ? `Shift ${this.activeShiftName} (${this.activeShiftRange})`
                    : `Shift ${this.activeShiftName}`;
            }
            return '';
        },

        get mapEmbedUrl() {
            if (this.latitude === null || this.longitude === null) {
                return null;
            }
            const delta = 0.0025;
            const left = (this.longitude - delta).toFixed(6);
            const bottom = (this.latitude - delta).toFixed(6);
            const right = (this.longitude + delta).toFixed(6);
            const top = (this.latitude + delta).toFixed(6);
            return `https://www.openstreetmap.org/export/embed.html?bbox=${left}%2C${bottom}%2C${right}%2C${top}&layer=mapnik&marker=${this.latitude.toFixed(6)}%2C${this.longitude.toFixed(6)}`;
        },

        chooseAction(action) {
            if (this.submitting) {
                return;
            }
            if (action === 'clock_out' && !this.canSelectClockOut) {
                return;
            }
            if (action === 'midnight_1' && !this.canSelectMidnight(1)) {
                return;
            }
            if (action === 'midnight_2' && !this.canSelectMidnight(2)) {
                return;
            }
            this.selectedAction = action;
            this.submitError = null;
        },

        selectShift(option) {
            if (!option || this.submitting) {
                return;
            }
            this.selectedShiftId = Number(option.id);
            if (this.hasOpenSession && this.selectedAction !== 'clock_in') {
                this.selectedAction = 'clock_in';
            }
            this.submitError = null;
        },

        async openCameraForSelectedAction() {
            if (!this.canOpenCamera) {
                return;
            }

            this.submitError = null;
            this.cameraOpen = true;
            document.body.style.overflow = 'hidden';

            if (this.gpsStatus !== 'ready' && this.gpsStatus !== 'loading') {
                this.refreshLocation();
            }

            await this.$nextTick();
            await this.startCamera();
        },

        closeCamera() {
            this.stopCamera();
            this.cameraOpen = false;
            this.cameraStatus = 'idle';
            this.cameraError = null;
            document.body.style.overflow = '';
        },

        async switchCamera() {
            if (!this.cameraOpen || this.switchingCamera || this.submitting) {
                return;
            }

            const previousFacing = this.facingMode;
            const targetFacing = previousFacing === 'user' ? 'environment' : 'user';
            this.switchingCamera = true;
            this.facingMode = targetFacing;

            const started = await this.startCamera();
            if (!started) {
                this.facingMode = previousFacing;
                await this.startCamera();
                this.submitError = 'Perangkat ini hanya mendukung satu kamera atau kamera tujuan tidak tersedia.';
            } else {
                this.submitError = null;
            }

            this.switchingCamera = false;
        },

        resetZoomState() {
            this.zoomSupported = false;
            this.zoomMin = 1;
            this.zoomMax = 1;
            this.zoomStep = 0.1;
            this.zoomValue = 1;
        },

        async syncCameraZoomCapabilities() {
            this.resetZoomState();

            if (!this.stream) {
                return;
            }

            const track = this.stream.getVideoTracks()[0];
            if (!track || typeof track.getCapabilities !== 'function') {
                return;
            }

            try {
                const capabilities = track.getCapabilities();
                const zoomCap = capabilities?.zoom;

                if (!zoomCap || typeof zoomCap.min !== 'number' || typeof zoomCap.max !== 'number' || zoomCap.max <= zoomCap.min) {
                    return;
                }

                this.zoomSupported = true;
                this.zoomMin = zoomCap.min;
                this.zoomMax = zoomCap.max;
                this.zoomStep = typeof zoomCap.step === 'number' && zoomCap.step > 0 ? zoomCap.step : 0.1;

                // Start at native 1.0x (or minimum zoom) to prevent unintended zoomed-in framing on multi-lens phones.
                const naturalZoom = zoomCap.min <= 1 && zoomCap.max >= 1 ? 1 : zoomCap.min;
                this.zoomValue = naturalZoom;

                const settings = typeof track.getSettings === 'function' ? track.getSettings() : null;
                if (typeof settings?.zoom === 'number' && Math.abs(settings.zoom - naturalZoom) > 0.05) {
                    await this.applyZoom(naturalZoom);
                }
            } catch {
                this.resetZoomState();
            }
        },

        async applyZoom(targetZoom) {
            if (!this.zoomSupported || !this.stream) {
                return;
            }

            const track = this.stream.getVideoTracks()[0];
            if (!track || typeof track.applyConstraints !== 'function') {
                return;
            }

            const clamped = Math.min(this.zoomMax, Math.max(this.zoomMin, Number(targetZoom) || this.zoomMin));
            this.zoomValue = Math.round(clamped * 100) / 100;

            try {
                await track.applyConstraints({
                    advanced: [{ zoom: this.zoomValue }],
                });
            } catch {
                try {
                    await track.applyConstraints({ zoom: this.zoomValue });
                } catch {
                    // Ignore silently on devices whose driver rejects dynamic zoom changes.
                }
            }
        },

        async stepZoom(direction) {
            if (!this.zoomSupported) {
                return;
            }
            const delta = Math.max(this.zoomStep, (this.zoomMax - this.zoomMin) / 8);
            await this.applyZoom(this.zoomValue + direction * delta);
        },

        async startCamera() {
            this.cameraStatus = 'loading';
            this.cameraError = null;
            this.resetZoomState();

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraStatus = 'error';
                this.cameraError = 'Browser atau koneksi Anda tidak mendukung akses kamera langsung. Buka melalui HTTPS atau localhost.';
                return false;
            }

            this.stopCamera();

            try {
                // Avoid forcing rigid portrait/landscape dimensions so each phone uses its native uncropped camera sensor ratio.
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: { ideal: this.facingMode },
                        },
                        audio: false,
                    });
                } catch {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: true,
                        audio: false,
                    });
                }

                await this.detectCameraDevices();
                await this.syncCameraZoomCapabilities();
                await this.$nextTick();

                if (!this.cameraOpen) {
                    this.stopCamera();
                    return false;
                }

                if (this.$refs.videoEl) {
                    this.$refs.videoEl.setAttribute('playsinline', 'true');
                    this.$refs.videoEl.muted = true;
                    this.$refs.videoEl.srcObject = this.stream;
                    await this.$refs.videoEl.play();
                }

                this.cameraStatus = 'ready';
                this.faceWarningAcknowledged = false;
                this.startFaceDetection();
                return true;
            } catch (err) {
                this.stopFaceDetection();
                this.cameraStatus = 'error';
                if (err?.name === 'NotAllowedError') {
                    this.cameraError = 'Izin kamera ditolak. Aktifkan izin kamera di pengaturan browser lalu tekan Coba Aktifkan Lagi.';
                } else if (err?.name === 'NotFoundError' || err?.name === 'OverconstrainedError') {
                    this.cameraError = 'Kamera yang dipilih tidak ditemukan pada perangkat ini.';
                } else {
                    this.cameraError = 'Gagal mengaktifkan kamera. Tutup aplikasi lain yang sedang memakai kamera lalu coba lagi.';
                }
                return false;
            }
        },

        stopCamera() {
            this.stopFaceDetection();
            if (this.stream) {
                this.stream.getTracks().forEach((track) => track.stop());
                this.stream = null;
            }
            if (this.$refs?.videoEl) {
                this.$refs.videoEl.srcObject = null;
            }
            this.resetZoomState();
        },

        clearFaceOverlay() {
            const overlay = this.$refs?.faceOverlayEl;
            if (!overlay) {
                return;
            }
            const ctx = overlay.getContext('2d');
            if (ctx) {
                ctx.clearRect(0, 0, overlay.width, overlay.height);
            }
        },

        drawFaceBoundingBoxes(boxes) {
            const overlay = this.$refs?.faceOverlayEl;
            const video = this.$refs?.videoEl;
            if (!overlay || !video || !video.videoWidth || !video.videoHeight) {
                return;
            }

            const rect = overlay.getBoundingClientRect();
            const viewW = Math.round(rect.width);
            const viewH = Math.round(rect.height);
            if (viewW <= 0 || viewH <= 0) {
                return;
            }

            if (overlay.width !== viewW || overlay.height !== viewH) {
                overlay.width = viewW;
                overlay.height = viewH;
            }

            const ctx = overlay.getContext('2d');
            if (!ctx) {
                return;
            }

            ctx.clearRect(0, 0, viewW, viewH);

            if (!Array.isArray(boxes) || boxes.length === 0) {
                return;
            }

            // Align raw video box coordinates to the object-contain video frame (and front-camera horizontal mirror).
            const scale = Math.min(viewW / video.videoWidth, viewH / video.videoHeight);
            const renderW = video.videoWidth * scale;
            const renderH = video.videoHeight * scale;
            const offsetX = (viewW - renderW) / 2;
            const offsetY = (viewH - renderH) / 2;
            const mirrored = this.facingMode === 'user';

            ctx.save();
            ctx.strokeStyle = '#34D399';
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.fillStyle = 'rgba(52, 211, 153, 0.10)';

            boxes.forEach((box) => {
                const drawW = box.width * scale;
                const drawH = box.height * scale;
                const rawX = box.x * scale;
                const drawX = mirrored
                    ? offsetX + (renderW - (rawX + drawW))
                    : offsetX + rawX;
                const drawY = offsetY + box.y * scale;
                const corner = Math.max(14, Math.min(28, Math.round(Math.min(drawW, drawH) * 0.22)));

                drawRoundedRectPath(ctx, drawX, drawY, drawW, drawH, 12);
                ctx.fill();

                ctx.beginPath();
                // Top-left
                ctx.moveTo(drawX, drawY + corner);
                ctx.lineTo(drawX, drawY);
                ctx.lineTo(drawX + corner, drawY);
                // Top-right
                ctx.moveTo(drawX + drawW - corner, drawY);
                ctx.lineTo(drawX + drawW, drawY);
                ctx.lineTo(drawX + drawW, drawY + corner);
                // Bottom-right
                ctx.moveTo(drawX + drawW, drawY + drawH - corner);
                ctx.lineTo(drawX + drawW, drawY + drawH);
                ctx.lineTo(drawX + drawW - corner, drawY + drawH);
                // Bottom-left
                ctx.moveTo(drawX + corner, drawY + drawH);
                ctx.lineTo(drawX, drawY + drawH);
                ctx.lineTo(drawX, drawY + drawH - corner);
                ctx.stroke();
            });

            ctx.restore();
        },

        async startFaceDetection() {
            this.stopFaceDetection();

            if (!this.cameraOpen || this.cameraStatus !== 'ready') {
                return;
            }

            if (this.facingMode !== 'user') {
                this.faceDetectorStatus = 'idle';
                return;
            }

            const sessionId = ++this.faceLoopSessionId;
            this.faceDetectorStatus = 'loading';
            this.faceDetected = false;
            this.faceCount = 0;

            if (!this.faceDetector) {
                this.faceDetector = createFaceDetector(this.faceModelUrl);
            }

            const initResult = await this.faceDetector.init();
            if (sessionId !== this.faceLoopSessionId || !this.cameraOpen) {
                return;
            }

            this.faceDetectorEngine = initResult.engine;
            if (!initResult.ready) {
                this.faceDetectorStatus = 'fallback';
                return;
            }

            this.faceDetectorStatus = 'ready';

            const runTick = async () => {
                if (sessionId !== this.faceLoopSessionId || !this.cameraOpen || this.submitting) {
                    return;
                }

                const video = this.$refs?.videoEl;
                if (video && video.readyState >= 2) {
                    const result = await this.faceDetector.detect(video);
                    if (sessionId !== this.faceLoopSessionId || !this.cameraOpen) {
                        return;
                    }

                    if (result.fallback) {
                        this.faceDetectorStatus = 'fallback';
                        this.faceDetectorEngine = 'fallback';
                        this.faceDetected = false;
                        this.faceCount = 0;
                        this.clearFaceOverlay();
                        return;
                    }

                    this.faceDetectorEngine = result.engine;
                    this.faceCount = result.boxes.length;
                    this.faceDetected = result.boxes.length > 0;
                    if (this.faceDetected) {
                        this.faceWarningAcknowledged = false;
                        if (this.submitError && this.submitError.includes('Wajah belum terdeteksi')) {
                            this.submitError = null;
                        }
                    }
                    this.drawFaceBoundingBoxes(result.boxes);
                }

                if (sessionId === this.faceLoopSessionId && this.cameraOpen) {
                    this.faceLoopTimer = window.setTimeout(runTick, 280);
                }
            };

            runTick();
        },

        stopFaceDetection() {
            this.faceLoopSessionId += 1;
            if (this.faceLoopTimer) {
                window.clearTimeout(this.faceLoopTimer);
                this.faceLoopTimer = null;
            }
            this.faceDetected = false;
            this.faceCount = 0;
            this.clearFaceOverlay();
        },

        refreshLocation() {
            this.gpsStatus = 'loading';
            this.gpsError = null;

            if (!navigator.geolocation) {
                this.gpsStatus = 'error';
                this.gpsError = 'Perangkat atau browser Anda tidak mendukung Geolocation GPS.';
                return;
            }

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = Number(position.coords.latitude);
                    const lng = Number(position.coords.longitude);
                    const acc = Number(position.coords.accuracy);

                    this.latitude = lat;
                    this.longitude = lng;
                    this.accuracy = Math.round(acc * 10) / 10;

                    if (this.offices.length > 0) {
                        const evaluations = this.offices.map((loc) => {
                            const dist = haversineDistanceMeters(
                                lat,
                                lng,
                                Number(loc.latitude),
                                Number(loc.longitude)
                            );
                            return {
                                ...loc,
                                distanceMeters: dist,
                                withinRadius: dist <= Number(loc.radiusMeters),
                            };
                        });

                        const sorted = [...evaluations].sort((a, b) => {
                            if (a.withinRadius !== b.withinRadius) {
                                return a.withinRadius ? -1 : 1;
                            }
                            return a.distanceMeters - b.distanceMeters;
                        });

                        this.officeEvaluations = evaluations;
                        this.office = sorted[0];
                        this.distanceMeters = sorted[0].distanceMeters;
                    } else if (this.office) {
                        this.distanceMeters = haversineDistanceMeters(
                            lat,
                            lng,
                            Number(this.office.latitude),
                            Number(this.office.longitude)
                        );
                    }

                    if (acc > MAX_GPS_ACCURACY_METERS) {
                        this.gpsStatus = 'rejected';
                        this.gpsError = `Akurasi GPS ditolak otomatis (±${Math.round(acc)} meter, batas maksimal 100 meter). Pindah ke area terbuka lalu tekan Perbarui GPS.`;
                        return;
                    }

                    this.gpsStatus = 'ready';
                },
                (err) => {
                    this.gpsStatus = 'error';
                    if (err.code === err.PERMISSION_DENIED) {
                        this.gpsError = 'Izin lokasi GPS ditolak. Aktifkan izin lokasi browser lalu tekan Perbarui GPS.';
                    } else if (err.code === err.TIMEOUT) {
                        this.gpsError = 'Sinyal GPS melebihi batas waktu 10 detik. Pindah ke area terbuka lalu tekan Perbarui GPS.';
                    } else {
                        this.gpsError = 'Lokasi GPS tidak terdeteksi. Pastikan layanan GPS perangkat aktif lalu tekan Perbarui GPS.';
                    }
                },
                {
                    enableHighAccuracy: true,
                    maximumAge: 0,
                    timeout: 10000,
                }
            );
        },

        drawBrandLogoStamp(ctx, x, y, boxWidth, boxHeight, logoImg) {
            ctx.save();

            drawRoundedRectPath(ctx, x, y, boxWidth, boxHeight, 10);
            ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(245, 177, 149, 0.75)';
            ctx.lineWidth = 1.5;
            ctx.stroke();

            const padX = Math.max(8, Math.round(boxWidth * 0.1));
            const padY = Math.max(6, Math.round(boxHeight * 0.12));

            if (logoImg && logoImg.naturalWidth > 0 && logoImg.naturalHeight > 0) {
                const maxLogoW = Math.max(16, boxWidth - padX * 2);
                const maxLogoH = Math.max(16, boxHeight - padY * 2);
                const ratio = Math.min(maxLogoW / logoImg.naturalWidth, maxLogoH / logoImg.naturalHeight);
                const drawW = Math.round(logoImg.naturalWidth * ratio);
                const drawH = Math.round(logoImg.naturalHeight * ratio);

                ctx.drawImage(
                    logoImg,
                    x + Math.round((boxWidth - drawW) / 2),
                    y + Math.round((boxHeight - drawH) / 2),
                    drawW,
                    drawH
                );
            } else {
                ctx.font = `700 ${Math.max(11, Math.round(boxHeight * 0.24))}px "Plus Jakarta Sans", system-ui, sans-serif`;
                ctx.fillStyle = '#2D3652';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('GayuhNet', x + boxWidth / 2, y + boxHeight / 2);
            }

            ctx.restore();
        },

        async renderWatermarkedPhoto() {
            const video = this.$refs.videoEl;
            const canvas = this.$refs.canvasEl;

            if (!video || !canvas || video.readyState < 2) {
                throw new Error('Kamera belum siap menangkap gambar. Tunggu sebentar lalu coba lagi.');
            }

            if (!this.brandLogoImage && (this.brandLogoUrl || this.brandLogoFallbackUrl)) {
                await this.preloadBrandLogo();
            }

            // Capture at exact native video stream aspect ratio without cropping.
            const rawW = video.videoWidth || 640;
            const rawH = video.videoHeight || 480;
            const scale = Math.min(1, MAX_CAPTURE_LONGEST_EDGE / Math.max(rawW, rawH));

            const width = Math.max(320, Math.round(rawW * scale));
            const height = Math.max(240, Math.round(rawH * scale));

            canvas.width = width;
            canvas.height = height;

            const ctx = canvas.getContext('2d');
            if (!ctx) {
                throw new Error('Canvas 2D tidak tersedia pada browser ini.');
            }

            // Mirror only front-camera frames so rear-camera text and all watermarks stay readable.
            ctx.save();
            if (this.facingMode === 'user') {
                ctx.translate(width, 0);
                ctx.scale(-1, 1);
            }
            ctx.drawImage(video, 0, 0, width, height);
            ctx.restore();

            const shortEdge = Math.min(width, height);
            const padding = Math.max(12, Math.round(shortEdge * 0.032));
            const lineHeight = Math.max(17, Math.round(shortEdge * 0.036));
            const panelHeight = Math.round(lineHeight * 4.8 + padding * 1.4);
            const panelY = height - panelHeight;

            // Bottom dark slate gradient stamp panel.
            const gradient = ctx.createLinearGradient(0, panelY - 26, 0, height);
            gradient.addColorStop(0, 'rgba(22, 29, 46, 0)');
            gradient.addColorStop(0.22, 'rgba(22, 29, 46, 0.84)');
            gradient.addColorStop(1, 'rgba(22, 29, 46, 0.96)');
            ctx.fillStyle = gradient;
            ctx.fillRect(0, panelY - 26, width, panelHeight + 26);

            ctx.fillStyle = '#F5B195';
            ctx.fillRect(padding, panelY + 4, Math.round(width * 0.14), 3);

            // Right side of the bottom stamp: clean GayuhNet logo card only (no map graphic, no duplicate logo).
            const logoBoxH = Math.max(58, Math.min(92, Math.round(panelHeight - padding * 1.15)));
            const logoBoxW = Math.max(82, Math.min(Math.round(width * 0.28), Math.round(logoBoxH * 1.32)));
            const logoBoxX = width - padding - logoBoxW;
            const logoBoxY = height - padding - logoBoxH;

            this.drawBrandLogoStamp(ctx, logoBoxX, logoBoxY, logoBoxW, logoBoxH, this.brandLogoImage);

            const textMaxWidth = Math.max(150, logoBoxX - padding * 2);
            const fontSizeTitle = Math.max(13, Math.round(shortEdge * 0.029));
            const fontSizeBody = Math.max(11, Math.round(shortEdge * 0.024));
            const actionLabel =
                this.selectedAction === 'clock_out'
                    ? 'CLOCK-OUT'
                    : this.selectedAction === 'midnight_1'
                        ? 'TENGAH MALAM 1'
                        : this.selectedAction === 'midnight_2'
                            ? 'TENGAH MALAM 2'
                            : 'CLOCK-IN';

            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';

            let cursorY = panelY + 14;
            ctx.font = `700 ${Math.max(10, fontSizeBody - 1)}px "Plus Jakarta Sans", system-ui, sans-serif`;
            const badgeTextWidth = ctx.measureText(actionLabel).width;
            const badgeW = badgeTextWidth + 14;
            const badgeH = fontSizeBody + 6;
            drawRoundedRectPath(ctx, padding, cursorY, badgeW, badgeH, 6);
            ctx.fillStyle = '#F5B195';
            ctx.fill();
            ctx.fillStyle = '#181F30';
            ctx.fillText(actionLabel, padding + 7, cursorY + 3);

            ctx.font = `700 ${fontSizeTitle}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = '#FFFFFF';
            ctx.fillText(
                `${this.employeeName} (${this.employeeCode})`,
                padding + badgeW + 8,
                cursorY,
                Math.max(96, textMaxWidth - badgeW - 8)
            );

            cursorY += lineHeight + 4;
            ctx.font = `600 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = '#F5B195';
            ctx.fillText(formatWibDateTime(this.serverMs), padding, cursorY, textMaxWidth);

            cursorY += lineHeight;
            ctx.font = `500 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = 'rgba(255, 255, 255, 0.94)';
            ctx.fillText(
                `GPS: ${this.latitude.toFixed(6)}, ${this.longitude.toFixed(6)} (±${this.accuracy}m)`,
                padding,
                cursorY,
                textMaxWidth
            );

            cursorY += lineHeight;
            const officeLabel = this.office
                ? `${this.office.name} • Jarak ${this.distanceMeters ?? 0}m`
                : 'Lokasi Kantor';
            ctx.fillStyle = 'rgba(255, 255, 255, 0.86)';
            ctx.fillText(officeLabel, padding, cursorY, textMaxWidth);

            // Prefer WebP on supporting browsers, falling back cleanly to JPEG (Safari/iOS WebKit) or PNG.
            let blob = await canvasToBlob(canvas, 'image/webp', 0.8);
            if (blob && blob.type === 'image/webp') {
                if (blob.size > TARGET_MAX_WEBP_BYTES) {
                    const compressed = await canvasToBlob(canvas, 'image/webp', 0.68);
                    if (compressed && compressed.type === 'image/webp') {
                        blob = compressed;
                    }
                }

                return { blob, extension: 'webp', formatLabel: 'WebP' };
            }

            blob = await canvasToBlob(canvas, 'image/jpeg', 0.85);
            if (blob && blob.type === 'image/jpeg') {
                if (blob.size > TARGET_MAX_WEBP_BYTES) {
                    const compressed = await canvasToBlob(canvas, 'image/jpeg', 0.72);
                    if (compressed && compressed.type === 'image/jpeg') {
                        blob = compressed;
                    }
                }

                return { blob, extension: 'jpg', formatLabel: 'JPEG' };
            }

            blob = await canvasToBlob(canvas, 'image/png');
            if (blob && blob.type === 'image/png') {
                return { blob, extension: 'png', formatLabel: 'PNG' };
            }

            throw new Error('Gagal memproses foto dari kamera. Muat ulang halaman lalu coba kembali.');
        },

        async submitAttendance() {
            if (!this.canSubmit) {
                return;
            }

            // When front camera face detector is active and no face is detected yet, run one immediate verification check
            // and warn gently on the first tap without permanently locking out employees in low-light environments.
            if (
                this.facingMode === 'user' &&
                this.faceDetectorStatus === 'ready' &&
                !this.faceDetected &&
                !this.faceWarningAcknowledged &&
                this.faceDetector &&
                this.$refs?.videoEl
            ) {
                const liveCheck = await this.faceDetector.detect(this.$refs.videoEl);
                if (liveCheck.fallback) {
                    this.faceDetectorStatus = 'fallback';
                } else if (liveCheck.boxes.length > 0) {
                    this.faceDetected = true;
                    this.faceCount = liveCheck.boxes.length;
                    this.drawFaceBoundingBoxes(liveCheck.boxes);
                } else {
                    this.faceWarningAcknowledged = true;
                    this.submitError = 'Wajah belum terdeteksi jelas. Arahkan wajah ke kamera lalu tekan Ambil Foto lagi (atau tekan sekali lagi untuk tetap memotret).';
                    return;
                }
            }

            const action = this.selectedAction;
            this.submitting = true;
            this.submitError = null;
            this.submitSuccess = null;
            this.stopFaceDetection();

            try {
                const captured = await this.renderWatermarkedPhoto();

                if (this.lastPhotoPreviewUrl) {
                    URL.revokeObjectURL(this.lastPhotoPreviewUrl);
                }
                this.lastPhotoPreviewUrl = URL.createObjectURL(captured.blob);
                this.lastPhotoSizeKb = Math.round((captured.blob.size / 1024) * 10) / 10;
                this.lastPhotoFormatLabel = captured.formatLabel;

                const isMidnight = action === 'midnight_1' || action === 'midnight_2';
                const formData = new FormData();
                formData.append('latitude', String(this.latitude));
                formData.append('longitude', String(this.longitude));
                formData.append('accuracy', String(this.accuracy));
                formData.append('client_stamped', '1');
                formData.append('photo', captured.blob, `selfie-${action}.${captured.extension}`);
                if (action === 'clock_in' && this.isDynamicShift && this.selectedShiftId) {
                    formData.append('shift_id', String(this.selectedShiftId));
                }
                if (isMidnight) {
                    formData.append('slot', action === 'midnight_2' ? '2' : '1');
                }

                const endpoint =
                    action === 'clock_in'
                        ? this.clockInUrl
                        : isMidnight
                            ? this.midnightCheckUrl
                            : this.clockOutUrl;

                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        Accept: 'application/json',
                    },
                    body: formData,
                    credentials: 'same-origin',
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const firstValidationError = payload?.errors
                        ? Object.values(payload.errors).flat()[0]
                        : null;
                    this.submitError = firstValidationError || payload?.message || 'Absensi gagal diproses oleh server.';
                    return;
                }

                this.submitSuccess = payload.message || 'Absensi berhasil dicatat.';
                this.lastResponseData = payload.data || null;

                if (action === 'clock_in') {
                    this.hasOpenSession = true;
                    this.sessionState = 'clock_out';
                    if (payload?.data?.work_date_label) {
                        this.activeWorkDateLabel = payload.data.work_date_label;
                    }
                    this.activeClockInAt = payload?.data?.clock_in_at || this.activeClockInAt;
                    this.activeClockOutAt = null;
                    this.activeClockOutOfficeName = null;
                    if (payload?.data?.clock_in_count) {
                        this.clockInCount = Number(payload.data.clock_in_count);
                    }
                    if (payload?.data?.shift_id) {
                        this.selectedShiftId = Number(payload.data.shift_id);
                    }
                    if (payload?.data?.shift_name) {
                        this.activeShiftName = payload.data.shift_name;
                    }
                    if (payload?.data?.shift_range) {
                        this.activeShiftRange = payload.data.shift_range;
                    }
                    if (typeof payload?.data?.is_night === 'boolean') {
                        this.activeShiftIsNight = payload.data.is_night;
                    } else if (typeof payload?.data?.is_overnight === 'boolean') {
                        this.activeShiftIsNight = payload.data.is_overnight;
                    }
                    if (payload?.data?.min_clock_out_timestamp_ms) {
                        this.minClockOutTimestampMs = Number(payload.data.min_clock_out_timestamp_ms);
                        this.minClockOutLabel = payload.data.min_clock_out_label || null;
                    }
                    this.midnightCheckpoints = payload?.data?.midnight_checkpoints || null;
                } else if (isMidnight) {
                    if (payload?.data?.midnight_checkpoints) {
                        this.midnightCheckpoints = payload.data.midnight_checkpoints;
                    }
                } else {
                    this.hasOpenSession = false;
                    this.sessionState = 'completed';
                    this.activeClockInAt = payload?.data?.clock_in_at || this.activeClockInAt;
                    this.activeClockOutAt = payload?.data?.clock_out_at || this.activeClockOutAt;
                    this.activeClockOutOfficeName = payload?.data?.clock_out_office_name || payload?.data?.office_name || this.office?.name || null;
                    this.minClockOutTimestampMs = null;
                    this.minClockOutLabel = null;
                    this.midnightCheckpoints = null;
                }

                this.selectedAction = null;
                this.closeCamera();
            } catch (err) {
                this.submitError = err?.message || 'Terjadi kendala saat mengambil foto atau menghubungi server.';
            } finally {
                this.submitting = false;
                if (this.cameraOpen && this.cameraStatus === 'ready' && this.facingMode === 'user') {
                    this.startFaceDetection();
                }
            }
        },
    }));
}

if (window.Alpine) {
    register(window.Alpine);
} else {
    window.__registerAttendanceCapture = register;
    document.addEventListener('alpine:init', () => register(window.Alpine));
}
