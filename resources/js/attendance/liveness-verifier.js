/**
 * Lightweight 1-step active 3D biometric liveness verifier.
 * Prevents 2-phone photo spoofing (pointing phone A at a photo on phone B) without frustrating real users:
 * 1) Single natural action (~1 second): gentle head turn left/right (3D nose-to-jaw parallax) or 1 quick blink
 * 2) Single-face, minimum face-size, and anti-face-swap continuity checks
 * 3) Gentle pixel-motion variance check to catch frozen/static screens without false positives
 */

const CHALLENGE_LABELS = {
    blink: 'Kedipkan mata 1 kali',
    turn_left: 'Tengok sedikit ke KIRI',
    turn_right: 'Tengok sedikit ke KANAN',
    nod_move: 'Gerakkan wajah sedikit ke samping',
};

const VERIFIED_VALIDITY_MS = 30000;
const FACE_LOST_RESET_MS = 2200;
const MIN_FACE_WIDTH_RATIO = 0.12;
const MAX_SINGLE_TICK_JUMP_RATIO = 0.55;
const STATIC_FRAME_DIFF_THRESHOLD = 0.42;
const STATIC_FRAME_STREAK_LIMIT = 18;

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

    // 3D yaw parallax: nose tip (30) relative to jaw outer edges (1 and 15).
    // Moving a flat 2D photo sideways does not change this internal 3D nose-to-jaw ratio.
    const leftEdgeX = pts[1].x;
    const rightEdgeX = pts[15].x;
    const span = rightEdgeX - leftEdgeX;
    let yaw = null;
    if (Math.abs(span) > 4) {
        const rawYaw = (pts[30].x - leftEdgeX) / span;
        yaw = mirrored ? 1 - rawYaw : rawYaw;
    }

    return { ear, yaw };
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
    let lastPickedChallenge = null;

    function buildChallenges(useLandmarks) {
        if (!useLandmarks) {
            return ['nod_move'];
        }

        const pool = ['turn_left', 'turn_right', 'blink'];
        const candidates = pool.filter((item) => item !== lastPickedChallenge);
        const picked = candidates[Math.floor(Math.random() * candidates.length)] || 'turn_left';
        lastPickedChallenge = picked;

        return [picked];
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

        let progressPercent = 0;
        if (state.verified) {
            progressPercent = 100;
        } else if (state.actionPeakReached) {
            progressPercent = 70;
        } else if (state.lastFaceSeenAt) {
            progressPercent = 30;
        }

        return {
            verified: state.verified,
            stepIndex: state.stepIndex,
            totalSteps: state.challenges.length,
            currentChallenge,
            instruction: state.verified
                ? 'Wajah siap! Tekan Ambil Foto'
                : CHALLENGE_LABELS[currentChallenge] || 'Arahkan wajah ke kamera',
            completed: [...state.completed],
            warning: state.warning,
            spoofSuspected: state.spoofSuspected,
            score: state.score,
            remainingSeconds: Math.ceil(remainingMs / 1000),
            progressPercent,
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
            state.score = state.useLandmarks ? 90 : 75;
        }
    }

    function update({ videoEl, boxes, landmarks, mirrored }) {
        const now = Date.now();
        const faceCount = Array.isArray(boxes) ? boxes.length : 0;

        // Expire stale verification after 30 seconds to prevent face-swap after passing liveness.
        if (state.verified && state.verifiedAt && now - state.verifiedAt > VERIFIED_VALIDITY_MS) {
            return reset(state.useLandmarks, 'Waktu verifikasi habis. Ulangi gerakan singkat sekali lagi.');
        }

        if (faceCount === 0) {
            if (state.lastFaceSeenAt && now - state.lastFaceSeenAt > FACE_LOST_RESET_MS && (state.stepIndex > 0 || state.verified)) {
                return reset(state.useLandmarks, 'Wajah sempat keluar dari bingkai. Arahkan wajah ke kamera.');
            }
            state.warning = null;
            return snapshot();
        }

        if (faceCount > 1) {
            return reset(
                state.useLandmarks,
                'Terdeteksi lebih dari 1 wajah. Pastikan hanya wajah Anda di depan kamera.'
            );
        }

        const box = boxes[0];
        const videoW = videoEl?.videoWidth || 640;
        const faceRatio = box.width / Math.max(1, videoW);

        if (faceRatio < MIN_FACE_WIDTH_RATIO) {
            state.warning = 'Dekatkan wajah sedikit ke kamera.';
            return snapshot();
        }

        // Continuity check: reject sudden bounding-box teleportation (face-to-phone swap mid-session).
        if (state.prevBox && state.verified) {
            const prevCx = state.prevBox.x + state.prevBox.width / 2;
            const prevCy = state.prevBox.y + state.prevBox.height / 2;
            const curCx = box.x + box.width / 2;
            const curCy = box.y + box.height / 2;
            const jumpRatio = Math.hypot(curCx - prevCx, curCy - prevCy) / Math.max(1, box.width);

            if (jumpRatio > MAX_SINGLE_TICK_JUMP_RATIO) {
                return reset(
                    state.useLandmarks,
                    'Posisi wajah berpindah tiba-tiba. Ulangi gerakan singkat.'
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
                state.warning = 'Gambar tampak statis seperti foto/layar HP. Gerakkan wajah Anda langsung.';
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

            // Collect calm neutral baseline samples on the first 3 frames.
            if (bio.ear !== null && state.earSamples.length < 3 && bio.ear > 0.2) {
                state.earSamples.push(bio.ear);
            }
            if (bio.yaw !== null && state.yawSamples.length < 3 && bio.yaw >= 0.35 && bio.yaw <= 0.65) {
                state.yawSamples.push(bio.yaw);
            }

            const earBase =
                state.earSamples.length > 0
                    ? state.earSamples.reduce((a, b) => a + b, 0) / state.earSamples.length
                    : 0.29;
            const yawBase =
                state.yawSamples.length > 0
                    ? state.yawSamples.reduce((a, b) => a + b, 0) / state.yawSamples.length
                    : 0.5;

            if (currentChallenge === 'blink' && bio.ear !== null) {
                const closeThreshold = Math.min(0.24, Math.max(0.18, earBase * 0.84));
                if (bio.ear <= closeThreshold) {
                    advanceChallenge();
                }
            } else if (currentChallenge === 'turn_left' && bio.yaw !== null) {
                const turnThreshold = Math.min(0.42, yawBase - 0.075);
                if (bio.yaw <= turnThreshold) {
                    advanceChallenge();
                }
            } else if (currentChallenge === 'turn_right' && bio.yaw !== null) {
                const turnThreshold = Math.max(0.58, yawBase + 0.075);
                if (bio.yaw >= turnThreshold) {
                    advanceChallenge();
                }
            }

            state.warning = null;
            return snapshot();
        }

        // Native-only fallback (no 68 landmarks): gentle horizontal head shift completes immediately.
        const centerXNorm = (box.x + box.width / 2) / Math.max(1, videoW);
        if (state.baselineBoxCenterX === null) {
            state.baselineBoxCenterX = centerXNorm;
        }
        if (Math.abs(centerXNorm - state.baselineBoxCenterX) >= 0.065) {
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
