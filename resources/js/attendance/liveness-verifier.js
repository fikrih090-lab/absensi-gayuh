/**
 * Active 3D biometric liveness & anti-screen-replay verifier.
 * Prevents 2-phone photo spoofing (pointing phone A at a photo on phone B) by requiring:
 * 1) Real-time randomized facial actions impossible for a flat photo (blink/mouth open + 3D head yaw parallax)
 * 2) Strict single-face, minimum face-size, and anti-face-swap continuity checks
 * 3) Pixel motion variance check to reject frozen/static frames
 */

const CHALLENGE_LABELS = {
    blink: 'Kedipkan mata Anda 1 kali',
    mouth_open: 'Buka mulut sebentar lalu tutup kembali',
    turn_left: 'Tengok kepala ke KIRI lalu hadap depan',
    turn_right: 'Tengok kepala ke KANAN lalu hadap depan',
    nod_move: 'Gerakkan wajah sedikit ke kiri lalu kembali ke tengah',
};

const VERIFIED_VALIDITY_MS = 10000;
const FACE_LOST_RESET_MS = 1100;
const MIN_FACE_WIDTH_RATIO = 0.15;
const MAX_SINGLE_TICK_JUMP_RATIO = 0.42;
const STATIC_FRAME_DIFF_THRESHOLD = 0.55;
const STATIC_FRAME_STREAK_LIMIT = 10;

function dist(a, b) {
    return Math.hypot(a.x - b.x, a.y - b.y);
}

function eyeAspectRatio(pts, indices) {
    const p1 = pts[indices[0]];
    const p2 = pts[indices[1]];
    const p3 = pts[indices[2]];
    const p4 = pts[indices[3]];
    const p5 = pts[indices[4]];
    const p6 = pts[indices[5]];
    if (!p1 || !p2 || !p3 || !p4 || !p5 || !p6) {
        return null;
    }
    const horiz = dist(p1, p4);
    if (horiz <= 1) {
        return null;
    }
    return (dist(p2, p6) + dist(p3, p5)) / (2 * horiz);
}

function computeBiometrics(pts, mirrored) {
    if (!Array.isArray(pts) || pts.length < 68) {
        return null;
    }

    const leftEar = eyeAspectRatio(pts, [36, 37, 38, 39, 40, 41]);
    const rightEar = eyeAspectRatio(pts, [42, 43, 44, 45, 46, 47]);
    const ear = leftEar !== null && rightEar !== null ? (leftEar + rightEar) / 2 : null;

    // Inner mouth height (62-66, 61-67, 63-65) over mouth width (48-54)
    const mouthWidth = dist(pts[48], pts[54]);
    const mouthHeight =
        (dist(pts[61], pts[67]) + dist(pts[62], pts[66]) + dist(pts[63], pts[65])) / 3;
    const mar = mouthWidth > 1 ? mouthHeight / mouthWidth : null;

    // 3D yaw parallax: nose tip (30) relative to jaw outer edges (1 and 15)
    const leftEdgeX = pts[1].x;
    const rightEdgeX = pts[15].x;
    const span = rightEdgeX - leftEdgeX;
    let yaw = null;
    if (Math.abs(span) > 4) {
        const rawYaw = (pts[30].x - leftEdgeX) / span;
        // Front camera preview is mirrored horizontally, so flip yaw to match user's visual left/right.
        yaw = mirrored ? 1 - rawYaw : rawYaw;
    }

    return { ear, mar, yaw };
}

function sampleFaceFrameDiff(videoEl, box, scratchCanvas, prevLuma) {
    if (!videoEl || !box || !scratchCanvas) {
        return { diff: null, luma: prevLuma };
    }

    try {
        const size = 32;
        if (scratchCanvas.width !== size || scratchCanvas.height !== size) {
            scratchCanvas.width = size;
            scratchCanvas.height = size;
        }
        const ctx = scratchCanvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) {
            return { diff: null, luma: prevLuma };
        }

        ctx.drawImage(videoEl, box.x, box.y, box.width, box.height, 0, 0, size, size);
        const data = ctx.getImageData(0, 0, size, size).data;
        const luma = new Uint8Array(size * size);
        for (let i = 0, j = 0; i < data.length; i += 4, j += 1) {
            luma[j] = (data[i] * 77 + data[i + 1] * 150 + data[i + 2] * 29) >> 8;
        }

        if (!prevLuma || prevLuma.length !== luma.length) {
            return { diff: 5, luma };
        }

        let totalDiff = 0;
        for (let i = 0; i < luma.length; i += 1) {
            totalDiff += Math.abs(luma[i] - prevLuma[i]);
        }

        return { diff: totalDiff / luma.length, luma };
    } catch {
        return { diff: null, luma: prevLuma };
    }
}

export function createLivenessSession(hasLandmarks = true) {
    const scratchCanvas = typeof document !== 'undefined' ? document.createElement('canvas') : null;

    function buildChallenges(useLandmarks) {
        if (!useLandmarks) {
            return ['nod_move'];
        }
        const action1 = Math.random() < 0.65 ? 'blink' : 'mouth_open';
        const action2 = Math.random() < 0.5 ? 'turn_left' : 'turn_right';
        return [action1, action2];
    }

    let state = null;

    function reset(useLandmarks = hasLandmarks, warningMessage = null) {
        const challenges = buildChallenges(useLandmarks);
        state = {
            useLandmarks,
            challenges,
            stepIndex: 0,
            completed: [],
            verified: false,
            verifiedAt: null,
            startedAt: Date.now(),
            lastFaceSeenAt: null,
            prevBox: null,
            prevLuma: null,
            staticStreak: 0,
            earSamples: [],
            marSamples: [],
            yawSamples: [],
            actionPeakReached: false,
            baselineBoxCenterX: null,
            warning: warningMessage,
            spoofSuspected: false,
            score: 0,
        };

        return snapshot();
    }

    function snapshot() {
        const currentChallenge = state.verified ? null : state.challenges[state.stepIndex] || null;
        const remainingMs =
            state.verified && state.verifiedAt
                ? Math.max(0, VERIFIED_VALIDITY_MS - (Date.now() - state.verifiedAt))
                : 0;

        return {
            verified: state.verified,
            stepIndex: state.stepIndex,
            totalSteps: state.challenges.length,
            currentChallenge,
            instruction: state.verified
                ? 'Wajah asli terverifikasi! Tekan Ambil Foto sekarang'
                : CHALLENGE_LABELS[currentChallenge] || 'Arahkan wajah ke kamera',
            completed: [...state.completed],
            warning: state.warning,
            spoofSuspected: state.spoofSuspected,
            score: state.score,
            remainingSeconds: Math.ceil(remainingMs / 1000),
            progressPercent: state.verified
                ? 100
                : Math.round((state.stepIndex / Math.max(1, state.challenges.length)) * 100),
        };
    }

    function advanceChallenge() {
        const done = state.challenges[state.stepIndex];
        if (done && !state.completed.includes(done)) {
            state.completed.push(done);
        }
        state.stepIndex += 1;
        state.actionPeakReached = false;
        state.warning = null;
        state.spoofSuspected = false;

        if (state.stepIndex >= state.challenges.length) {
            state.verified = true;
            state.verifiedAt = Date.now();
            state.score = state.useLandmarks ? 92 : 72;
        }
    }

    function update({ videoEl, boxes, landmarks, mirrored }) {
        const now = Date.now();
        const faceCount = Array.isArray(boxes) ? boxes.length : 0;

        // Expire stale verification after 10 seconds to prevent face-swap after passing liveness.
        if (state.verified && state.verifiedAt && now - state.verifiedAt > VERIFIED_VALIDITY_MS) {
            return reset(state.useLandmarks, 'Waktu verifikasi wajah habis. Ulangi gerakan singkat untuk keamanan.');
        }

        if (faceCount === 0) {
            if (state.lastFaceSeenAt && now - state.lastFaceSeenAt > FACE_LOST_RESET_MS && (state.stepIndex > 0 || state.verified)) {
                return reset(state.useLandmarks, 'Wajah sempat hilang dari kamera. Ulangi verifikasi wajah asli.');
            }
            state.warning = null;
            return snapshot();
        }

        if (faceCount > 1) {
            return reset(
                state.useLandmarks,
                'Terdeteksi lebih dari 1 wajah. Pastikan hanya wajah Anda di depan kamera (bukan layar HP lain).'
            );
        }

        const box = boxes[0];
        const videoW = videoEl?.videoWidth || 640;
        const faceRatio = box.width / Math.max(1, videoW);

        if (faceRatio < MIN_FACE_WIDTH_RATIO) {
            state.warning = 'Wajah terlalu jauh. Dekatkan wajah Anda ke dalam bingkai oval.';
            return snapshot();
        }

        // Continuity check: reject sudden bounding-box teleportation (classic face-to-phone swap mid-session).
        if (state.prevBox && (state.stepIndex > 0 || state.verified)) {
            const prevCx = state.prevBox.x + state.prevBox.width / 2;
            const prevCy = state.prevBox.y + state.prevBox.height / 2;
            const curCx = box.x + box.width / 2;
            const curCy = box.y + box.height / 2;
            const jumpRatio = Math.hypot(curCx - prevCx, curCy - prevCy) / Math.max(1, box.width);

            if (jumpRatio > MAX_SINGLE_TICK_JUMP_RATIO) {
                return reset(
                    state.useLandmarks,
                    'Posisi wajah berpindah tiba-tiba. Jangan arahkan kamera ke HP lain; ulangi verifikasi.'
                );
            }
        }

        state.prevBox = box;
        state.lastFaceSeenAt = now;

        // Passive static-frame check (catches frozen virtual cameras or dead-still mounted photo screens).
        const motion = sampleFaceFrameDiff(videoEl, box, scratchCanvas, state.prevLuma);
        state.prevLuma = motion.luma;
        if (motion.diff !== null) {
            if (motion.diff < STATIC_FRAME_DIFF_THRESHOLD) {
                state.staticStreak += 1;
            } else {
                state.staticStreak = 0;
            }

            if (state.staticStreak >= STATIC_FRAME_STREAK_LIMIT) {
                state.spoofSuspected = true;
                state.warning = 'Gambar kamera tampak statis seperti foto/layar HP. Gerakkan wajah Anda secara langsung.';
                if (state.verified) {
                    return reset(state.useLandmarks, state.warning);
                }
                return snapshot();
            }
        }

        if (state.verified) {
            state.warning = null;
            return snapshot();
        }

        const currentChallenge = state.challenges[state.stepIndex];
        const pts = Array.isArray(landmarks) && landmarks.length > 0 ? landmarks[0] : null;

        if (state.useLandmarks && pts && pts.length >= 68) {
            const bio = computeBiometrics(pts, mirrored);
            if (!bio) {
                return snapshot();
            }

            // Collect calm neutral baseline samples on the first frames.
            if (bio.ear !== null && state.earSamples.length < 5 && bio.ear > 0.21) {
                state.earSamples.push(bio.ear);
            }
            if (bio.mar !== null && state.marSamples.length < 5 && bio.mar < 0.35) {
                state.marSamples.push(bio.mar);
            }
            if (bio.yaw !== null && state.yawSamples.length < 5 && bio.yaw >= 0.38 && bio.yaw <= 0.62) {
                state.yawSamples.push(bio.yaw);
            }

            const earBase =
                state.earSamples.length > 0
                    ? state.earSamples.reduce((a, b) => a + b, 0) / state.earSamples.length
                    : 0.29;
            const marBase =
                state.marSamples.length > 0
                    ? state.marSamples.reduce((a, b) => a + b, 0) / state.marSamples.length
                    : 0.14;
            const yawBase =
                state.yawSamples.length > 0
                    ? state.yawSamples.reduce((a, b) => a + b, 0) / state.yawSamples.length
                    : 0.5;

            if (currentChallenge === 'blink' && bio.ear !== null) {
                const closeThreshold = Math.min(0.23, Math.max(0.17, earBase * 0.78));
                const reopenThreshold = Math.min(0.26, Math.max(0.21, earBase * 0.87));

                if (!state.actionPeakReached && bio.ear <= closeThreshold) {
                    state.actionPeakReached = true;
                } else if (state.actionPeakReached && bio.ear >= reopenThreshold) {
                    advanceChallenge();
                }
            } else if (currentChallenge === 'mouth_open' && bio.mar !== null) {
                const openThreshold = Math.max(0.36, marBase + 0.16);
                const closeThreshold = Math.max(0.24, marBase + 0.08);

                if (!state.actionPeakReached && bio.mar >= openThreshold) {
                    state.actionPeakReached = true;
                } else if (state.actionPeakReached && bio.mar <= closeThreshold) {
                    advanceChallenge();
                }
            } else if (currentChallenge === 'turn_left' && bio.yaw !== null) {
                const turnThreshold = Math.min(0.39, yawBase - 0.1);
                if (!state.actionPeakReached && bio.yaw <= turnThreshold) {
                    state.actionPeakReached = true;
                } else if (state.actionPeakReached && bio.yaw >= 0.4 && bio.yaw <= 0.62) {
                    advanceChallenge();
                }
            } else if (currentChallenge === 'turn_right' && bio.yaw !== null) {
                const turnThreshold = Math.max(0.61, yawBase + 0.1);
                if (!state.actionPeakReached && bio.yaw >= turnThreshold) {
                    state.actionPeakReached = true;
                } else if (state.actionPeakReached && bio.yaw >= 0.38 && bio.yaw <= 0.6) {
                    advanceChallenge();
                }
            }

            state.warning = null;
            return snapshot();
        }

        // Native-only fallback (no 68 landmarks): require controlled horizontal movement + return to center.
        const centerXNorm = (box.x + box.width / 2) / Math.max(1, videoW);
        if (state.baselineBoxCenterX === null) {
            state.baselineBoxCenterX = centerXNorm;
        }
        if (!state.actionPeakReached && Math.abs(centerXNorm - state.baselineBoxCenterX) >= 0.09) {
            state.actionPeakReached = true;
        } else if (state.actionPeakReached && Math.abs(centerXNorm - state.baselineBoxCenterX) <= 0.05) {
            advanceChallenge();
        }

        state.warning = null;
        return snapshot();
    }

    reset(hasLandmarks);

    return {
        reset,
        update,
        snapshot,
    };
}
