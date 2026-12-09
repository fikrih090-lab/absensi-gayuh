let cachedFaceApiModule = null;
let cachedModelPromise = null;

async function loadLocalFaceApi(modelBaseUrl) {
    if (!cachedFaceApiModule) {
        cachedFaceApiModule = await import('@vladmandic/face-api');
    }

    if (!cachedModelPromise) {
        cachedModelPromise = cachedFaceApiModule.nets.tinyFaceDetector
            .loadFromUri(modelBaseUrl)
            .catch((error) => {
                cachedModelPromise = null;
                throw error;
            });
    }

    await cachedModelPromise;

    return cachedFaceApiModule;
}

/**
 * Create a resilient local-only face detector session:
 * 1) Browser native FaceDetector API when available and functional
 * 2) Local @vladmandic/face-api TinyFaceDetector loaded from /models/face-api (zero external CDN)
 * 3) Safe fallback mode that never locks out unsupported devices
 */
export function createFaceDetector(modelBaseUrl = '/models/face-api') {
    let engine = 'idle';
    let nativeDetector = null;
    let faceApi = null;
    let mlOptions = null;

    async function initLocalMl() {
        try {
            faceApi = await loadLocalFaceApi(modelBaseUrl);
            mlOptions = new faceApi.TinyFaceDetectorOptions({
                inputSize: 224,
                scoreThreshold: 0.45,
            });
            engine = 'local-ml';

            return { ready: true, engine };
        } catch {
            engine = 'fallback';

            return { ready: false, engine };
        }
    }

    async function init() {
        if (engine === 'native' || engine === 'local-ml') {
            return { ready: true, engine };
        }

        if (typeof window !== 'undefined' && typeof window.FaceDetector === 'function') {
            try {
                nativeDetector = new window.FaceDetector({
                    fastMode: true,
                    maxDetectedFaces: 2,
                });
                engine = 'native';

                return { ready: true, engine };
            } catch {
                nativeDetector = null;
            }
        }

        return initLocalMl();
    }

    async function detect(videoEl) {
        if (!videoEl || videoEl.readyState < 2 || !videoEl.videoWidth || !videoEl.videoHeight) {
            return { engine, boxes: [], fallback: engine === 'fallback' };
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

                return { engine: 'native', boxes, fallback: false };
            } catch {
                // Some browsers expose FaceDetector constructor but throw NotSupportedError at runtime; downgrade to local ML.
                nativeDetector = null;
                const mlState = await initLocalMl();
                if (!mlState.ready) {
                    return { engine: 'fallback', boxes: [], fallback: true };
                }
            }
        }

        if (engine === 'local-ml' && faceApi && mlOptions) {
            try {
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

                return { engine: 'local-ml', boxes, fallback: false };
            } catch {
                engine = 'fallback';

                return { engine: 'fallback', boxes: [], fallback: true };
            }
        }

        return { engine: 'fallback', boxes: [], fallback: true };
    }

    return {
        init,
        detect,
        getEngine: () => engine,
    };
}
