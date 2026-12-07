import { formatWibDateTime, formatWibLongDate, formatWibTime } from './wib-clock';

const EARTH_RADIUS_METERS = 6371000;
const MAX_GPS_ACCURACY_METERS = 100;
const TARGET_MAX_WEBP_BYTES = 120 * 1024;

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

function register(Alpine) {
    Alpine.data('attendanceCapture', (config) => ({
        mode: config.mode,
        initialMode: config.mode,
        hasOpenSession: Boolean(config.hasOpenSession),
        clockInCount: Number(config.clockInCount) || 0,
        isReclockInMode: false,
        employeeName: config.employeeName,
        employeeCode: config.employeeCode,
        isFlexibleLocation: Boolean(config.isFlexibleLocation),
        isDynamicShift: Boolean(config.isDynamicShift),
        shiftOptions: Array.isArray(config.shiftOptions) ? config.shiftOptions : [],
        selectedShiftId: config.selectedShiftId ? Number(config.selectedShiftId) : null,
        minClockOutTimestampMs: config.minClockOutTimestampMs ? Number(config.minClockOutTimestampMs) : null,
        minClockOutLabel: config.minClockOutLabel || null,
        office: config.office,
        clockInUrl: config.clockInUrl,
        clockOutUrl: config.clockOutUrl,
        csrfToken: config.csrfToken,

        serverMs: Number(config.serverTimestampMs) || Date.now(),
        clockTimer: null,

        stream: null,
        cameraStatus: 'idle',
        cameraError: null,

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

            if (this.mode !== 'completed') {
                this.startCamera();
                this.refreshLocation();
            }

            window.addEventListener('beforeunload', () => this.stopCamera());
        },

        destroy() {
            if (this.clockTimer) {
                window.clearInterval(this.clockTimer);
            }
            this.stopCamera();
            if (this.lastPhotoPreviewUrl) {
                URL.revokeObjectURL(this.lastPhotoPreviewUrl);
            }
        },

        get formattedServerTime() {
            return formatWibTime(this.serverMs);
        },

        get formattedServerDate() {
            return formatWibLongDate(this.serverMs);
        },

        get withinRadius() {
            if (!this.office || this.distanceMeters === null) {
                return false;
            }
            return this.distanceMeters <= Number(this.office.radiusMeters);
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

        selectShift(option) {
            if (!option || this.mode !== 'clock_in' || this.submitting) {
                return;
            }
            this.selectedShiftId = Number(option.id);
        },

        enterReclockInMode() {
            if (this.submitting) {
                return;
            }
            this.isReclockInMode = true;
            this.mode = 'clock_in';
            this.submitError = null;
            this.submitSuccess = null;

            if (this.cameraStatus !== 'ready') {
                this.startCamera();
            }
            if (this.gpsStatus !== 'ready') {
                this.refreshLocation();
            }
        },

        cancelReclockInMode() {
            if (this.submitting) {
                return;
            }
            this.isReclockInMode = false;
            this.mode = this.hasOpenSession ? 'clock_out' : 'completed';
            this.submitError = null;
            if (this.mode === 'completed') {
                this.stopCamera();
            }
        },

        get isBeforeMinClockOut() {
            return (
                this.mode === 'clock_out' &&
                this.minClockOutTimestampMs !== null &&
                this.serverMs < this.minClockOutTimestampMs
            );
        },

        get locationAllowed() {
            if (this.gpsStatus !== 'ready') {
                return false;
            }
            return this.withinRadius || this.isFlexibleLocation;
        },

        get canSubmit() {
            return (
                this.mode !== 'completed' &&
                !this.submitting &&
                !this.isBeforeMinClockOut &&
                this.cameraStatus === 'ready' &&
                this.gpsStatus === 'ready' &&
                this.accuracy !== null &&
                this.accuracy <= MAX_GPS_ACCURACY_METERS &&
                this.locationAllowed
            );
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

        async startCamera() {
            this.cameraStatus = 'loading';
            this.cameraError = null;

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraStatus = 'error';
                this.cameraError = 'Browser atau koneksi Anda tidak mendukung akses kamera langsung. Buka melalui HTTPS atau localhost.';
                return;
            }

            this.stopCamera();

            try {
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: 'user',
                            width: { ideal: 960 },
                            height: { ideal: 1280 },
                        },
                        audio: false,
                    });
                } catch {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'user' },
                        audio: false,
                    });
                }

                await this.$nextTick();

                if (this.$refs.videoEl) {
                    this.$refs.videoEl.setAttribute('playsinline', 'true');
                    this.$refs.videoEl.muted = true;
                    this.$refs.videoEl.srcObject = this.stream;
                    await this.$refs.videoEl.play();
                }

                this.cameraStatus = 'ready';
            } catch (err) {
                this.cameraStatus = 'error';
                if (err?.name === 'NotAllowedError') {
                    this.cameraError = 'Izin kamera ditolak. Aktifkan izin kamera depan di pengaturan browser lalu tekan Coba Aktifkan Kamera Lagi.';
                } else if (err?.name === 'NotFoundError') {
                    this.cameraError = 'Kamera depan tidak ditemukan pada perangkat ini.';
                } else {
                    this.cameraError = 'Gagal mengaktifkan kamera depan. Tutup aplikasi lain yang sedang memakai kamera lalu muat ulang.';
                }
            }
        },

        stopCamera() {
            if (this.stream) {
                this.stream.getTracks().forEach((track) => track.stop());
                this.stream = null;
            }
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

                    if (this.office) {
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

        async renderWatermarkedPhoto() {
            const video = this.$refs.videoEl;
            const canvas = this.$refs.canvasEl;

            if (!video || !canvas || video.readyState < 2) {
                throw new Error('Kamera belum siap menangkap gambar. Tunggu sebentar lalu coba lagi.');
            }

            const rawW = video.videoWidth || 640;
            const rawH = video.videoHeight || 480;
            const scale = Math.min(1, 720 / Math.max(rawW, rawH));

            const width = Math.max(320, Math.round(rawW * scale));
            const height = Math.max(240, Math.round(rawH * scale));

            canvas.width = width;
            canvas.height = height;

            const ctx = canvas.getContext('2d');
            if (!ctx) {
                throw new Error('Canvas 2D tidak tersedia pada browser ini.');
            }

            // Mirror only the camera frame so watermark text remains readable.
            ctx.save();
            ctx.translate(width, 0);
            ctx.scale(-1, 1);
            ctx.drawImage(video, 0, 0, width, height);
            ctx.restore();

            const padding = Math.round(width * 0.032);
            const lineHeight = Math.max(17, Math.round(width * 0.033));
            const panelHeight = Math.round(lineHeight * 4.5 + padding * 1.4);
            const panelY = height - panelHeight;

            const gradient = ctx.createLinearGradient(0, panelY - 24, 0, height);
            gradient.addColorStop(0, 'rgba(37, 44, 66, 0)');
            gradient.addColorStop(0.22, 'rgba(37, 44, 66, 0.82)');
            gradient.addColorStop(1, 'rgba(37, 44, 66, 0.94)');
            ctx.fillStyle = gradient;
            ctx.fillRect(0, panelY - 24, width, panelHeight + 24);

            ctx.fillStyle = '#F5B195';
            ctx.fillRect(padding, panelY + 4, Math.round(width * 0.14), 3);

            const fontSizeTitle = Math.max(13, Math.round(width * 0.028));
            const fontSizeBody = Math.max(11, Math.round(width * 0.023));
            const actionLabel = this.mode === 'clock_in' ? 'CLOCK-IN' : 'CLOCK-OUT';

            ctx.textBaseline = 'top';

            let cursorY = panelY + 14;
            ctx.font = `700 ${fontSizeTitle}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = '#FFFFFF';
            ctx.fillText(`${this.employeeName} (${this.employeeCode})`, padding, cursorY);

            ctx.font = `700 ${Math.max(10, fontSizeBody - 1)}px "Plus Jakarta Sans", system-ui, sans-serif`;
            const badgeTextWidth = ctx.measureText(actionLabel).width;
            const badgeW = badgeTextWidth + 16;
            const badgeH = fontSizeBody + 8;
            const badgeX = width - padding - badgeW;
            ctx.fillStyle = '#F5B195';
            ctx.beginPath();
            if (typeof ctx.roundRect === 'function') {
                ctx.roundRect(badgeX, cursorY - 2, badgeW, badgeH, 6);
            } else {
                ctx.rect(badgeX, cursorY - 2, badgeW, badgeH);
            }
            ctx.fill();
            ctx.fillStyle = '#2D3652';
            ctx.fillText(actionLabel, badgeX + 8, cursorY + 2);

            cursorY += lineHeight + 2;
            ctx.font = `600 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = '#F5B195';
            ctx.fillText(formatWibDateTime(this.serverMs), padding, cursorY);

            cursorY += lineHeight;
            ctx.font = `500 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.fillStyle = 'rgba(255, 255, 255, 0.94)';
            ctx.fillText(
                `GPS: ${this.latitude.toFixed(6)}, ${this.longitude.toFixed(6)} (±${this.accuracy}m)`,
                padding,
                cursorY
            );

            cursorY += lineHeight;
            const officeLabel = this.office
                ? `${this.office.name} • Jarak ${this.distanceMeters ?? 0}m`
                : 'Lokasi Kantor';
            ctx.fillStyle = 'rgba(255, 255, 255, 0.85)';
            ctx.fillText(officeLabel, padding, cursorY);

            // Prefer WebP on supporting browsers, falling back cleanly to JPEG (Safari/iOS WebKit) or PNG.
            let blob = await canvasToBlob(canvas, 'image/webp', 0.75);
            if (blob && blob.type === 'image/webp') {
                if (blob.size > TARGET_MAX_WEBP_BYTES) {
                    const compressed = await canvasToBlob(canvas, 'image/webp', 0.62);
                    if (compressed && compressed.type === 'image/webp') {
                        blob = compressed;
                    }
                }

                return { blob, extension: 'webp', formatLabel: 'WebP' };
            }

            blob = await canvasToBlob(canvas, 'image/jpeg', 0.82);
            if (blob && blob.type === 'image/jpeg') {
                if (blob.size > TARGET_MAX_WEBP_BYTES) {
                    const compressed = await canvasToBlob(canvas, 'image/jpeg', 0.68);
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

            this.submitting = true;
            this.submitError = null;
            this.submitSuccess = null;

            try {
                const captured = await this.renderWatermarkedPhoto();

                if (this.lastPhotoPreviewUrl) {
                    URL.revokeObjectURL(this.lastPhotoPreviewUrl);
                }
                this.lastPhotoPreviewUrl = URL.createObjectURL(captured.blob);
                this.lastPhotoSizeKb = Math.round((captured.blob.size / 1024) * 10) / 10;
                this.lastPhotoFormatLabel = captured.formatLabel;

                const formData = new FormData();
                formData.append('latitude', String(this.latitude));
                formData.append('longitude', String(this.longitude));
                formData.append('accuracy', String(this.accuracy));
                formData.append('photo', captured.blob, `selfie-${this.mode}.${captured.extension}`);
                if (this.mode === 'clock_in' && this.isDynamicShift && this.selectedShiftId) {
                    formData.append('shift_id', String(this.selectedShiftId));
                }

                const endpoint = this.mode === 'clock_in' ? this.clockInUrl : this.clockOutUrl;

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

                if (this.mode === 'clock_in') {
                    this.hasOpenSession = true;
                    this.isReclockInMode = false;
                    this.mode = 'clock_out';
                    if (payload?.data?.clock_in_count) {
                        this.clockInCount = Number(payload.data.clock_in_count);
                    }
                    if (payload?.data?.shift_id) {
                        this.selectedShiftId = Number(payload.data.shift_id);
                    }
                    if (payload?.data?.min_clock_out_timestamp_ms) {
                        this.minClockOutTimestampMs = Number(payload.data.min_clock_out_timestamp_ms);
                        this.minClockOutLabel = payload.data.min_clock_out_label || null;
                    }
                } else {
                    this.hasOpenSession = false;
                    this.isReclockInMode = false;
                    this.mode = 'completed';
                    this.stopCamera();
                }
            } catch (err) {
                this.submitError = err?.message || 'Terjadi kendala saat mengambil foto atau menghubungi server.';
            } finally {
                this.submitting = false;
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
