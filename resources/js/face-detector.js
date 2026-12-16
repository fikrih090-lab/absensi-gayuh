let cachedFaceApiModule = null;
let cachedModelPromise = null;
let cachedLandmarksReady = false;
let cachedRecognitionPromise = null;
let cachedRecognitionReady = false;

async function loadLocalFaceApi(modelBaseUrl) {
    if (!cachedFaceApiModule) {
        cachedFaceApiModule = await import('@vladmandic/face-api');
    }

    if (!cachedModelPromise) {
        cachedModelPromise = Promise.all([
            cachedFaceApiModule.nets.tinyFaceDetector.loadFromUri(modelBaseUrl),
            cachedFaceApiModule.nets.faceLandmark68TinyNet
                .loadFromUri(modelBaseUrl)
                .then(() => {
                    cachedLandmarksReady = true;
                })
                .catch(() => {
                    cachedLandmarksReady = false;
                }),
        ]).catch((error) => {
            cachedModelPromise = null;
            cachedLandmarksReady = false;
            throw error;
        });
    }

    await cachedModelPromise;

    return {
        faceApi: cachedFaceApiModule,
        hasLandmarks: cachedLandmarksReady,
    };
}

async function loadLocalRecognitionModel(modelBaseUrl) {
    const loaded = await loadLocalFaceApi(modelBaseUrl);
    if (!loaded.hasLandmarks) {
        return false;
    }

    if (cachedRecognitionReady) {
        return true;
    }

    if (!cachedRecognitionPromise) {
        cachedRecognitionPromise = loaded.faceApi.nets.faceRecognitionNet
            .loadFromUri(modelBaseUrl)
            .then(() => {
                cachedRecognitionReady = true;
                return true;
            })
            .catch(() => {
                cachedRecognitionPromise = null;
                cachedRecognitionReady = false;
                return false;
            });
    }

    return cachedRecognitionPromise;
}

export function computeDescriptorDistance(a, b) {
    if (!Array.isArray(a) || !Array.isArray(b) || a.length !== 128 || b.length !== 128) {
        return Infinity;
    }

    let sum = 0;
    for (let i = 0; i < 128; i += 1) {
        const diff = Number(a[i]) - Number(b[i]);
        sum += diff * diff;
    }

    return Math.sqrt(sum);
}

export function bestDescriptorDistance(probe, enrolledList) {
    if (!Array.isArray(probe) || probe.length !== 128 || !Array.isArray(enrolledList) || enrolledList.length === 0) {
        return Infinity;
    }

    let best = Infinity;
    for (const sample of enrolledList) {
        const distance = computeDescriptorDistance(probe, sample);
        if (distance < best) {
            best = distance;
        }
    }

    return best;
}

/**
 * Create a resilient local-only face + 68-landmark + 128-d face recognition detector session:
 * 1) Local @vladmandic/face-api TinyFaceDetector + FaceLandmark68TinyNet + FaceRecognitionNet from /models/face-api
 * 2) Browser native FaceDetector API when local ML fails to initialize
 * 3) Safe fallback mode that flags the record for HRD review instead of locking out legacy hardware
 */
export function createFaceDetector(modelBaseUrl = '/models/face-api') {
    let engine = 'idle';
    let nativeDetector = null;
    let faceApi = null;
    let mlOptions = null;
    let landmarksAvailable = false;

    async function initLocalMl() {
        try {
            const loaded = await loadLocalFaceApi(modelBaseUrl);
            faceApi = loaded.faceApi;
            landmarksAvailable = loaded.hasLandmarks;
            mlOptions = new faceApi.TinyFaceDetectorOptions({
                inputSize: 224,
                scoreThreshold: 0.45,
            });
            engine = 'local-ml';

            return { ready: true, engine, hasLandmarks: landmarksAvailable };
        } catch {
            return { ready: false, engine: 'fallback', hasLandmarks: false };
        }
    }

    async function initNative() {
        if (typeof window !== 'undefined' && typeof window.FaceDetector === 'function') {
            try {
                nativeDetector = new window.FaceDetector({
                    fastMode: true,
                    maxDetectedFaces: 3,
                });
                engine = 'native';
                landmarksAvailable = false;

                return { ready: true, engine, hasLandmarks: false };
            } catch {
                nativeDetector = null;
            }
        }

        engine = 'fallback';

        return { ready: false, engine: 'fallback', hasLandmarks: false };
    }

    async function init() {
        if (engine === 'local-ml' || engine === 'native') {
            return { ready: true, engine, hasLandmarks: landmarksAvailable };
        }

        const mlState = await initLocalMl();
        if (mlState.ready) {
            return mlState;
        }

        return initNative();
    }

    async function ensureRecognitionReady() {
        if (engine !== 'local-ml') {
            const state = await init();
            if (!state.ready || engine !== 'local-ml') {
                return false;
            }
        }

        return loadLocalRecognitionModel(modelBaseUrl);
    }

    async function detect(videoEl) {
        if (!videoEl || videoEl.readyState < 2 || !videoEl.videoWidth || !videoEl.videoHeight) {
            return { engine, boxes: [], landmarks: [], hasLandmarks: landmarksAvailable, fallback: engine === 'fallback' };
        }

        if (engine === 'local-ml' && faceApi && mlOptions) {
            try {
                if (landmarksAvailable) {
                    const detections = await faceApi
                        .detectAllFaces(videoEl, mlOptions)
                        .withFaceLandmarks(true);

                    const list = Array.isArray(detections) ? detections : [];
                    const boxes = [];
                    const landmarks = [];

                    list.forEach((item) => {
                        const box = item?.detection?.box;
                        if (box && box.width > 0 && box.height > 0) {
                            boxes.push({
                                x: Number(box.x),
                                y: Number(box.y),
                                width: Number(box.width),
                                height: Number(box.height),
                            });
                            const pts = item?.landmarks?.positions || [];
                            landmarks.push(
                                pts.map((pt) => ({
                                    x: Number(pt.x),
                                    y: Number(pt.y),
                                }))
                            );
                        }
                    });

                    return { engine: 'local-ml', boxes, landmarks, hasLandmarks: true, fallback: false };
                }

                const detections = await faceApi.detectAllFaces(videoEl, mlOptions);
                const boxes = (Array.isArray(detections) ? detections : [])
                    .map((det) => det?.box)
                    .filter((box) => box && box.width > 0 && box.height > 0)
                    .map((box) => ({
                        x: Number(box.x),
                        y: Number(box.y),
                        width: Number(box.width),
                        height: Number(box.height),
                    }));

                return { engine: 'local-ml', boxes, landmarks: [], hasLandmarks: false, fallback: false };
            } catch {
                const nativeState = await initNative();
                if (!nativeState.ready) {
                    return { engine: 'fallback', boxes: [], landmarks: [], hasLandmarks: false, fallback: true };
                }
            }
        }

        if (engine === 'native' && nativeDetector) {
            try {
                const faces = await nativeDetector.detect(videoEl);
                const boxes = (Array.isArray(faces) ? faces : [])
                    .map((face) => face?.boundingBox)
                    .filter((box) => box && box.width > 0 && box.height > 0)
                    .map((box) => ({
                        x: Number(box.x),
                        y: Number(box.y),
                        width: Number(box.width),
                        height: Number(box.height),
                    }));

                return { engine: 'native', boxes, landmarks: [], hasLandmarks: false, fallback: false };
            } catch {
                nativeDetector = null;
                engine = 'fallback';

                return { engine: 'fallback', boxes: [], landmarks: [], hasLandmarks: false, fallback: true };
            }
        }

        return { engine: 'fallback', boxes: [], landmarks: [], hasLandmarks: false, fallback: true };
    }

    /**
     * Extract a single 128-d face descriptor from the live video frame (used on-demand for enrollment and 1:1 matching).
     */
    async function extractDescriptor(videoEl) {
        if (!videoEl || videoEl.readyState < 2 || !videoEl.videoWidth || !videoEl.videoHeight) {
            return null;
        }

        const ready = await ensureRecognitionReady();
        if (!ready || !faceApi || !mlOptions) {
            return { unavailable: true, descriptor: null };
        }

        try {
            const detections = await faceApi
                .detectAllFaces(videoEl, mlOptions)
                .withFaceLandmarks(true)
                .withFaceDescriptors();

            const list = Array.isArray(detections) ? detections : [];
            if (list.length !== 1 || !list[0]?.descriptor) {
                return { unavailable: false, faceCount: list.length, descriptor: null };
            }

            const descriptor = Array.from(list[0].descriptor).map((val) => Math.round(Number(val) * 10000) / 10000);

            return {
                unavailable: false,
                faceCount: 1,
                descriptor,
            };
        } catch {
            return { unavailable: true, descriptor: null };
        }
    }

    return {
        init,
        detect,
        ensureRecognitionReady,
        extractDescriptor,
        getEngine: () => engine,
        hasLandmarks: () => landmarksAvailable,
    };
}
