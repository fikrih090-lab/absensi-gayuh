import { formatWibDateTime } from '../wib-clock';

const TARGET_MAX_WEBP_BYTES = 160 * 1024;
const MAX_CAPTURE_LONGEST_EDGE = 1080;

function canvasToBlob(canvas, mimeType, quality) {
    return new Promise((resolve) => {
        try {
            canvas.toBlob((blob) => resolve(blob), mimeType, quality);
        } catch {
            resolve(null);
        }
    });
}

export function loadImageSafe(url) {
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

export function drawRoundedRectPath(ctx, x, y, width, height, radius) {
    ctx.beginPath();
    if (typeof ctx.roundRect === 'function') {
        ctx.roundRect(x, y, width, height, radius);
    } else {
        ctx.rect(x, y, width, height);
    }
}

export function drawFaceOverlayBoxes(overlay, video, boxes, mirrored) {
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
        ctx.moveTo(drawX, drawY + corner);
        ctx.lineTo(drawX, drawY);
        ctx.lineTo(drawX + corner, drawY);

        ctx.moveTo(drawX + drawW - corner, drawY);
        ctx.lineTo(drawX + drawW, drawY);
        ctx.lineTo(drawX + drawW, drawY + corner);

        ctx.moveTo(drawX + drawW, drawY + drawH - corner);
        ctx.lineTo(drawX + drawW, drawY + drawH);
        ctx.lineTo(drawX + drawW - corner, drawY + drawH);

        ctx.moveTo(drawX + corner, drawY + drawH);
        ctx.lineTo(drawX, drawY + drawH);
        ctx.lineTo(drawX, drawY + drawH - corner);
        ctx.stroke();
    });

    ctx.restore();
}

export function drawBrandLogoStamp(ctx, x, y, boxWidth, boxHeight, logoImg) {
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
}

export async function encodeStampedPhoto({
    video,
    canvas,
    facingMode,
    brandLogoImage,
    selectedAction,
    employeeName,
    employeeCode,
    serverMs,
    latitude,
    longitude,
    accuracy,
    office,
    distanceMeters,
    drawLogoFn = drawBrandLogoStamp,
}) {
    if (!video || !canvas || video.readyState < 2) {
        throw new Error('Kamera belum siap menangkap gambar. Tunggu sebentar lalu coba lagi.');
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
    if (facingMode === 'user') {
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

    const gradient = ctx.createLinearGradient(0, panelY - 26, 0, height);
    gradient.addColorStop(0, 'rgba(22, 29, 46, 0)');
    gradient.addColorStop(0.22, 'rgba(22, 29, 46, 0.84)');
    gradient.addColorStop(1, 'rgba(22, 29, 46, 0.96)');
    ctx.fillStyle = gradient;
    ctx.fillRect(0, panelY - 26, width, panelHeight + 26);

    ctx.fillStyle = '#F5B195';
    ctx.fillRect(padding, panelY + 4, Math.round(width * 0.14), 3);

    const logoBoxH = Math.max(58, Math.min(92, Math.round(panelHeight - padding * 1.15)));
    const logoBoxW = Math.max(82, Math.min(Math.round(width * 0.28), Math.round(logoBoxH * 1.32)));
    const logoBoxX = width - padding - logoBoxW;
    const logoBoxY = height - padding - logoBoxH;

    drawLogoFn(ctx, logoBoxX, logoBoxY, logoBoxW, logoBoxH, brandLogoImage);

    const textMaxWidth = Math.max(150, logoBoxX - padding * 2);
    const fontSizeTitle = Math.max(13, Math.round(shortEdge * 0.029));
    const fontSizeBody = Math.max(11, Math.round(shortEdge * 0.024));
    const actionLabel =
        selectedAction === 'clock_out'
            ? 'CLOCK-OUT'
            : selectedAction === 'midnight_1'
                ? 'TENGAH MALAM 1'
                : selectedAction === 'midnight_2'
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
        `${employeeName} (${employeeCode})`,
        padding + badgeW + 8,
        cursorY,
        Math.max(96, textMaxWidth - badgeW - 8)
    );

    cursorY += lineHeight + 4;
    ctx.font = `600 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
    ctx.fillStyle = '#F5B195';
    ctx.fillText(formatWibDateTime(serverMs), padding, cursorY, textMaxWidth);

    cursorY += lineHeight;
    ctx.font = `500 ${fontSizeBody}px "Plus Jakarta Sans", system-ui, sans-serif`;
    ctx.fillStyle = 'rgba(255, 255, 255, 0.94)';
    ctx.fillText(
        `GPS: ${latitude.toFixed(6)}, ${longitude.toFixed(6)} (±${accuracy}m)`,
        padding,
        cursorY,
        textMaxWidth
    );

    cursorY += lineHeight;
    const officeLabel = office
        ? `${office.name} • Jarak ${distanceMeters ?? 0}m`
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
}
