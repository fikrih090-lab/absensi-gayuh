import { formatWibLongDate, formatWibTime } from './wib-clock';
import { bestDescriptorDistance, computeDescriptorDistance, createFaceDetector } from './face-detector';
import { MAX_GPS_ACCURACY_METERS, evaluateOfficeLocations } from './attendance/geo-utils';
import { createLivenessSession } from './attendance/liveness-verifier';
import {
    drawBrandLogoStamp,
    drawFaceOverlayBoxes,
    encodeStampedPhoto,
    loadImageSafe,
} from './attendance/watermark-renderer';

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
        enrollFaceUrl: config.enrollFaceUrl || null,
        faceEnrolled: Boolean(config.faceEnrolled),
        faceEnrolledAtLabel: config.faceEnrolledAtLabel || null,
        faceDescriptors: Array.isArray(config.faceDescriptors) ? config.faceDescriptors : [],
        csrfToken: config.csrfToken,
        brandLogoUrl: config.brandLogoUrl || null,
        brandLogoFallbackUrl: config.brandLogoFallbackUrl || null,
        brandLogoImage: null,
        faceModelUrl: config.faceModelUrl || '/models/face-api',

        serverMs: Number(config.serverTimestampMs) || Date.now(),
        clockTimer: null,

        cameraOpen: false,
        cameraMode: 'attendance',
        facingMode: 'user',
        hasMultipleCameras: false,
        switchingCamera: false,
        stream: null,
        cameraStatus: 'idle',
        cameraError: null,

        enrollingFace: false,
        enrollSamplesCollected: 0,
        enrollTotalSamples: 3,
        enrollError: null,
        faceMatchStatus: 'idle',
        faceMatchDistance: null,
        matchedProbeDescriptor: null,

        faceDetector: null,
        faceDetectorStatus: 'idle',
        faceDetectorEngine: null,
        faceHasLandmarks: false,
        faceDetected: false,
        faceCount: 0,
        livenessSession: null,
        livenessVerified: false,
        livenessStepIndex: 0,
        livenessTotalSteps: 1,
        livenessInstruction: 'Arahkan wajah ke kamera',
        livenessCompleted: [],
        livenessWarning: null,
        livenessSpoofSuspected: false,
        livenessScore: 0,
        livenessRemainingSeconds: 0,
        livenessProgressPercent: 0,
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
            if (this.faceDetectorStatus === 'loading') {
                return 'Menyiapkan deteksi wajah...';
            }
            if (this.faceDetectorStatus === 'fallback') {
                return 'Mode standar aktif';
            }
            if (this.cameraMode === 'enroll') {
                if (this.enrollingFace) {
                    return `Menyimpan data wajah (${this.enrollSamplesCollected}/${this.enrollTotalSamples})...`;
                }
                if (this.faceCount > 1) {
                    return `Wajah terdeteksi (${this.faceCount}) - hanya boleh 1 wajah`;
                }
                if (this.faceDetected) {
                    return this.livenessInstruction || 'Wajah terdeteksi';
                }
                return 'Arahkan wajah ke kamera untuk pendaftaran 1x';
            }
            if (this.faceDetectorStatus === 'ready') {
                if (this.livenessVerified && this.faceDetected && this.faceCount === 1) {
                    if (this.faceEnrolled) {
                        if (this.faceMatchStatus === 'matching') {
                            return 'Mencocokkan wajah terdaftar...';
                        }
                        if (this.faceMatchStatus === 'mismatch') {
                            return 'Wajah tidak cocok dengan pemilik akun';
                        }
                        if (this.faceMatchStatus === 'matched') {
                            return `Wajah cocok & siap (${this.livenessRemainingSeconds} dtk)`;
                        }
                    }
                    return `Wajah siap (${this.livenessRemainingSeconds} dtk)`;
                }
                if (this.faceCount > 1) {
                    return `Wajah terdeteksi (${this.faceCount}) - hanya boleh 1 wajah`;
                }
                if (this.faceDetected) {
                    return this.livenessInstruction || 'Wajah terdeteksi';
                }
                return 'Arahkan wajah ke kamera';
            }
            return 'Arahkan wajah ke kamera';
        },

        get withinRadius() {
            if (!this.office || this.distanceMeters === null) {
                return false;
            }
            return this.distanceMeters <= Number(this.office.radiusMeters);
        },

        get livenessReadyForCapture() {
            if (this.cameraMode === 'enroll') {
                return false;
            }
            if (this.faceDetectorStatus === 'fallback') {
                return true;
            }
            if (this.faceDetectorStatus !== 'ready') {
                return false;
            }
            const baseOk =
                this.livenessVerified &&
                this.faceDetected &&
                this.faceCount === 1 &&
                !this.livenessSpoofSuspected;
            if (!baseOk) {
                return false;
            }
            if (this.faceEnrolled) {
                return this.faceMatchStatus === 'matched' || this.faceMatchStatus === 'unavailable';
            }
            return true;
        },

        get cameraBannerMessage() {
            if (this.cameraMode === 'enroll') {
                if (this.enrollError) {
                    return this.enrollError;
                }
                if (this.enrollingFace) {
                    return `Tahan sebentar, merekam wajah (${this.enrollSamplesCollected}/${this.enrollTotalSamples})...`;
                }
                return this.livenessWarning || this.livenessInstruction;
            }
            if (this.faceMatchStatus === 'matching') {
                return 'Mencocokkan wajah Anda dengan data terdaftar...';
            }
            if (this.faceMatchStatus === 'mismatch') {
                return 'Wajah tidak cocok dengan data terdaftar akun ini! Pastikan Anda absen sendiri.';
            }
            if (this.livenessVerified && this.faceEnrolled && this.faceMatchStatus === 'matched') {
                return 'Wajah cocok! Tekan Ambil Foto';
            }
            return this.livenessWarning || this.livenessInstruction;
        },

        get cameraSubmitHint() {
            if (this.cameraMode === 'enroll' || this.submitting || this.canSubmit) {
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
            if (this.faceDetectorStatus === 'loading') {
                return 'Menyiapkan deteksi wajah...';
            }
            if (this.faceMatchStatus === 'matching') {
                return 'Mencocokkan wajah dengan data wajah terdaftar...';
            }
            if (this.faceMatchStatus === 'mismatch') {
                return 'Wajah tidak cocok dengan pemilik akun. Tekan Coba Ulang atau hubungi HRD jika perlu reset wajah.';
            }
            if (this.faceDetectorStatus === 'ready' && !this.livenessReadyForCapture) {
                return this.livenessWarning || this.livenessInstruction || 'Lakukan gerakan singkat untuk membuka tombol Ambil Foto.';
            }
            return 'Pastikan kamera, verifikasi wajah, dan GPS siap sebelum mengambil foto.';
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
                this.locationAllowed &&
                this.livenessReadyForCapture
            );
        },

        get activeActionTitle() {
            if (this.cameraMode === 'enroll') {
                return 'Daftar Wajah 1 Kali (Verifikasi Pemilik Akun)';
            }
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

        async openFaceEnrollment() {
            if (this.submitting || this.enrollingFace || this.faceEnrolled) {
                return;
            }

            this.submitError = null;
            this.submitSuccess = null;
            this.enrollError = null;
            this.enrollSamplesCollected = 0;
            this.cameraMode = 'enroll';
            this.cameraOpen = true;
            document.body.style.overflow = 'hidden';

            await this.$nextTick();
            await this.startCamera();
        },

        async openCameraForSelectedAction() {
            if (!this.canOpenCamera) {
                return;
            }

            this.submitError = null;
            this.enrollError = null;
            this.cameraMode = 'attendance';
            this.faceMatchStatus = 'idle';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;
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
            this.cameraMode = 'attendance';
            this.enrollingFace = false;
            this.enrollError = null;
            this.faceMatchStatus = 'idle';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;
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
            drawFaceOverlayBoxes(
                this.$refs?.faceOverlayEl,
                this.$refs?.videoEl,
                boxes,
                this.facingMode === 'user'
            );
        },

        applyLivenessSnapshot(snap) {
            if (!snap) {
                return;
            }
            this.livenessVerified = Boolean(snap.verified);
            this.livenessStepIndex = Number(snap.stepIndex) || 0;
            this.livenessTotalSteps = Number(snap.totalSteps) || 1;
            this.livenessInstruction = snap.instruction || 'Arahkan wajah ke kamera';
            this.livenessCompleted = Array.isArray(snap.completed) ? snap.completed : [];
            this.livenessWarning = snap.warning || null;
            this.livenessSpoofSuspected = Boolean(snap.spoofSuspected);
            this.livenessScore = Number(snap.score) || 0;
            this.livenessRemainingSeconds = Number(snap.remainingSeconds) || 0;
            this.livenessProgressPercent = Number(snap.progressPercent) || 0;
        },

        resetLivenessChallenge() {
            this.faceMatchStatus = 'idle';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;
            this.enrollError = null;
            if (this.livenessSession) {
                this.applyLivenessSnapshot(this.livenessSession.reset(this.faceHasLandmarks));
            }
        },

        retryFaceMatch() {
            if (this.cameraMode === 'enroll') {
                this.enrollError = null;
                this.enrollSamplesCollected = 0;
                this.enrollingFace = false;
                if (this.livenessSession) {
                    this.applyLivenessSnapshot(this.livenessSession.reset(this.faceHasLandmarks));
                }
                return;
            }
            this.faceMatchStatus = 'idle';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;
        },

        async runFaceEnrollmentCapture() {
            if (this.enrollingFace || !this.cameraOpen || this.cameraMode !== 'enroll' || !this.enrollFaceUrl) {
                return;
            }

            const video = this.$refs?.videoEl;
            if (!video || !this.faceDetector) {
                return;
            }

            this.enrollingFace = true;
            this.enrollError = null;
            this.enrollSamplesCollected = 0;

            const livenessChallengesPayload = this.livenessCompleted.join(',');
            const livenessScorePayload = this.livenessScore || 90;

            try {
                const samples = [];
                let attempts = 0;

                while (samples.length < this.enrollTotalSamples && attempts < 8 && this.cameraOpen && this.cameraMode === 'enroll') {
                    attempts += 1;
                    const extracted = await this.faceDetector.extractDescriptor(video);
                    if (extracted?.unavailable) {
                        this.enrollError = 'Perangkat ini tidak mendukung perekaman fitur wajah. Anda tetap dapat absen seperti biasa.';
                        return;
                    }
                    if (extracted?.descriptor) {
                        if (samples.length === 0 || computeDescriptorDistance(samples[0], extracted.descriptor) <= 0.6) {
                            samples.push(extracted.descriptor);
                            this.enrollSamplesCollected = samples.length;
                        }
                    }
                    if (samples.length < this.enrollTotalSamples) {
                        await new Promise((resolve) => window.setTimeout(resolve, 260));
                    }
                }

                if (!this.cameraOpen || this.cameraMode !== 'enroll') {
                    return;
                }

                if (samples.length === 0) {
                    this.enrollError = 'Wajah belum terbaca jelas. Pastikan cahaya cukup lalu tekan Coba Ulang.';
                    return;
                }

                const response = await fetch(this.enrollFaceUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        descriptors: samples,
                        liveness_status: 'verified',
                        liveness_challenges: livenessChallengesPayload || 'turn_left',
                        liveness_score: livenessScorePayload,
                    }),
                });

                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const firstErr = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
                    this.enrollError = firstErr || payload?.message || 'Gagal menyimpan data wajah. Coba lagi.';
                    return;
                }

                this.faceEnrolled = true;
                this.faceDescriptors = Array.isArray(payload?.data?.descriptors) ? payload.data.descriptors : samples;
                this.faceEnrolledAtLabel = payload?.data?.enrolled_at || 'Baru saja';
                this.submitSuccess = payload?.message || 'Data wajah berhasil didaftarkan (1 kali).';
                this.lastResponseData = null;
                this.closeCamera();
            } catch {
                this.enrollError = 'Terjadi gangguan jaringan saat menyimpan data wajah. Coba lagi.';
            } finally {
                this.enrollingFace = false;
            }
        },

        async runEnrolledFaceMatch() {
            if (!this.faceEnrolled || !this.cameraOpen || this.cameraMode !== 'attendance' || this.faceMatchStatus === 'matching') {
                return;
            }

            const video = this.$refs?.videoEl;
            if (!video || !this.faceDetector) {
                return;
            }

            this.faceMatchStatus = 'matching';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;

            const extracted = await this.faceDetector.extractDescriptor(video);
            if (!this.cameraOpen || this.cameraMode !== 'attendance') {
                return;
            }

            if (!extracted || extracted.unavailable) {
                this.faceMatchStatus = 'unavailable';
                return;
            }

            if (!extracted.descriptor) {
                // Retry on next detection tick when face was temporarily blurry or off-angle.
                this.faceMatchStatus = 'idle';
                return;
            }

            const distance = bestDescriptorDistance(extracted.descriptor, this.faceDescriptors);
            this.faceMatchDistance = Math.round(distance * 1000) / 1000;

            if (distance <= 0.65) {
                this.matchedProbeDescriptor = extracted.descriptor;
                this.faceMatchStatus = 'matched';
            } else {
                this.matchedProbeDescriptor = null;
                this.faceMatchStatus = 'mismatch';
            }
        },

        async startFaceDetection() {
            this.stopFaceDetection();

            if (!this.cameraOpen || this.cameraStatus !== 'ready') {
                return;
            }

            // Enforce active liveness on BOTH front and rear cameras to prevent 2-phone photo spoofing via rear camera.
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
            this.faceHasLandmarks = Boolean(initResult.hasLandmarks);
            if (!initResult.ready) {
                this.faceDetectorStatus = 'fallback';
                return;
            }

            this.livenessSession = createLivenessSession(this.faceHasLandmarks);
            this.applyLivenessSnapshot(this.livenessSession.snapshot());
            this.faceDetectorStatus = 'ready';

            // Preload local face recognition weights in the background while user completes the 1-step check.
            if ((this.cameraMode === 'enroll' || this.faceEnrolled) && this.faceHasLandmarks) {
                this.faceDetector.ensureRecognitionReady().catch(() => {});
            }

            const runTick = async () => {
                if (sessionId !== this.faceLoopSessionId || !this.cameraOpen || this.submitting) {
                    return;
                }

                const video = this.$refs?.videoEl;
                if (video && video.readyState >= 2 && !this.enrollingFace && this.faceMatchStatus !== 'matching') {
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

                    if (this.livenessSession) {
                        const snap = this.livenessSession.update({
                            videoEl: video,
                            boxes: result.boxes,
                            landmarks: result.landmarks || [],
                            mirrored: this.facingMode === 'user',
                        });
                        this.applyLivenessSnapshot(snap);

                        // If liveness reset (e.g. face lost or expired), also clear previous face match result.
                        if (!snap.verified && this.faceMatchStatus !== 'idle') {
                            this.faceMatchStatus = 'idle';
                            this.faceMatchDistance = null;
                            this.matchedProbeDescriptor = null;
                        }
                    }

                    this.drawFaceBoundingBoxes(result.boxes);

                    if (this.livenessVerified && this.faceDetected && this.faceCount === 1) {
                        if (this.cameraMode === 'enroll' && !this.enrollingFace && !this.enrollError) {
                            this.runFaceEnrollmentCapture();
                        } else if (this.cameraMode === 'attendance' && this.faceEnrolled && this.faceMatchStatus === 'idle') {
                            this.runEnrolledFaceMatch();
                        }
                    }
                }

                if (sessionId === this.faceLoopSessionId && this.cameraOpen) {
                    this.faceLoopTimer = window.setTimeout(runTick, 120);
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
            this.livenessVerified = false;
            this.livenessStepIndex = 0;
            this.livenessCompleted = [];
            this.livenessWarning = null;
            this.livenessSpoofSuspected = false;
            this.livenessScore = 0;
            this.livenessRemainingSeconds = 0;
            this.livenessProgressPercent = 0;
            this.faceMatchStatus = 'idle';
            this.faceMatchDistance = null;
            this.matchedProbeDescriptor = null;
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

                    const evaluated = evaluateOfficeLocations(this.offices, this.office, lat, lng);
                    this.officeEvaluations = evaluated.evaluations;
                    this.office = evaluated.nearestOffice;
                    this.distanceMeters = evaluated.distanceMeters;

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

        async renderWatermarkedPhoto() {
            if (!this.brandLogoImage && (this.brandLogoUrl || this.brandLogoFallbackUrl)) {
                await this.preloadBrandLogo();
            }

            return encodeStampedPhoto({
                video: this.$refs.videoEl,
                canvas: this.$refs.canvasEl,
                facingMode: this.facingMode,
                brandLogoImage: this.brandLogoImage,
                selectedAction: this.selectedAction,
                employeeName: this.employeeName,
                employeeCode: this.employeeCode,
                serverMs: this.serverMs,
                latitude: this.latitude,
                longitude: this.longitude,
                accuracy: this.accuracy,
                office: this.office,
                distanceMeters: this.distanceMeters,
                drawLogoFn: drawBrandLogoStamp,
            });
        },

        async submitAttendance() {
            if (!this.canSubmit) {
                return;
            }

            // Snapshot liveness & face-match proof right before pausing detection loop.
            const livenessStatusPayload =
                this.faceDetectorStatus === 'ready'
                    ? (this.livenessSpoofSuspected ? 'spoof_suspected' : (this.livenessVerified ? 'verified' : 'failed'))
                    : 'fallback';
            const livenessChallengesPayload = this.livenessCompleted.join(',');
            const livenessScorePayload = this.livenessScore;
            const probeDescriptorPayload = this.matchedProbeDescriptor ? JSON.stringify(this.matchedProbeDescriptor) : null;

            if (this.faceDetectorStatus === 'ready' && livenessStatusPayload !== 'verified') {
                this.submitError = 'Verifikasi keaslian wajah belum selesai. Ikuti instruksi gerakan wajah secara langsung.';
                return;
            }
            if (this.faceDetectorStatus === 'ready' && this.faceEnrolled && this.faceMatchStatus === 'mismatch') {
                this.submitError = 'Wajah tidak cocok dengan data wajah terdaftar akun Anda.';
                return;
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
                formData.append('liveness_status', livenessStatusPayload);
                if (livenessChallengesPayload) {
                    formData.append('liveness_challenges', livenessChallengesPayload);
                }
                formData.append('liveness_score', String(livenessScorePayload));
                if (probeDescriptorPayload) {
                    formData.append('face_descriptor', probeDescriptorPayload);
                }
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
                if (this.cameraOpen && this.cameraStatus === 'ready') {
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
