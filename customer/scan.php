<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = (int) $_SESSION['user']['id'];

$stmt = $pdo->prepare('SELECT name, points_balance FROM users WHERE id = ? AND is_active = 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scan QR - KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .scanner-wrap { max-width: 520px; margin: 0 auto; }

        .viewfinder { position: relative; width: 100%; aspect-ratio: 1 / 1; border: 4px solid var(--ink); border-radius: 28px; overflow: hidden; background: var(--ink); box-shadow: 9px 9px 0 var(--ink); }
        .viewfinder video { width: 100%; height: 100%; object-fit: cover; display: none; }
        .viewfinder.live video { display: block; }

        .vf-idle {
            position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 24px; gap: 8px;
            background: var(--sky); background-image: radial-gradient(rgba(255,255,255,.55) 2.5px, transparent 2.5px); background-size: 22px 22px;
        }
        .viewfinder.live .vf-idle { display: none; }
        .vf-idle .big { font-size: 70px; animation: bob 2.6s ease-in-out infinite; filter: drop-shadow(4px 4px 0 var(--ink)); }
        .vf-idle h4 { margin: 0; font-size: 28px; color: var(--ink); }
        .vf-idle p { margin: 0; color: var(--ink); font-weight: 800; }

        .vf-frame { position: absolute; inset: 14%; pointer-events: none; display: none; }
        .viewfinder.live .vf-frame { display: block; }
        .vf-frame i { position: absolute; width: 40px; height: 40px; border: 6px solid var(--sun); filter: drop-shadow(2px 2px 0 var(--ink)); }
        .vf-frame i:nth-child(1) { top: 0; left: 0; border-right: 0; border-bottom: 0; }
        .vf-frame i:nth-child(2) { top: 0; right: 0; border-left: 0; border-bottom: 0; }
        .vf-frame i:nth-child(3) { bottom: 0; left: 0; border-right: 0; border-top: 0; }
        .vf-frame i:nth-child(4) { bottom: 0; right: 0; border-left: 0; border-top: 0; }
        .vf-laser { position: absolute; left: 8%; right: 8%; height: 5px; top: 10%; background: var(--main); border: 2px solid var(--ink); border-radius: 4px; animation: laser 2s ease-in-out infinite; display: none; }
        .viewfinder.live .vf-laser { display: block; }
        @keyframes laser { 0%, 100% { top: 14%; } 50% { top: 84%; } }

        .viewfinder.found { animation: shake .4s; }
        @keyframes shake { 25% { transform: translateX(-8px) rotate(-1deg); } 75% { transform: translateX(8px) rotate(1deg); } }

        .scan-status { text-align: center; font-weight: 800; min-height: 26px; margin-top: 18px; }
        .scan-status.err { color: #d62f1b; }
        .scan-status.ok { color: #0a9a76; }

        .alt-card { margin-top: 22px; }
        .token-input { font-family: monospace; font-size: 12px; }
    </style>
</head>
<body>

<?php require_once '../includes/customer-navbar.php'; ?>

<div class="container py-4 py-md-5">
    <div class="scanner-wrap">

        <div class="text-center mb-4 reveal">
            <h2 class="mb-1">Scan your toy's QR 📷</h2>
            <p class="mb-0">Hold the code inside the frame – we'll find it automatically.</p>
        </div>

        <div class="viewfinder reveal" id="viewfinder">
            <video id="video" playsinline muted></video>
            <div class="vf-idle">
                <div class="big">📦</div>
                <h4>Ready to scan?</h4>
                <p>Tap the button below to turn on your camera</p>
            </div>
            <div class="vf-frame"><i></i><i></i><i></i><i></i></div>
            <div class="vf-laser"></div>
        </div>

        <div class="scan-status" id="status" role="status" aria-live="polite"></div>

        <div class="d-grid gap-2 mt-2">
            <button type="button" class="btn btn-primary btn-lg" id="startBtn">📷 Start camera</button>
            <button type="button" class="btn btn-outline-primary d-none" id="stopBtn">Stop camera</button>
        </div>

        <!-- Fallbacks: work even when the camera is blocked or the site is not on HTTPS -->
        <div class="page-card alt-card reveal">
            <h5 class="mb-1">Camera not working?</h5>
            <p class="small mb-3">Take or choose a photo of the QR code, or paste its link.</p>

            <input type="file" id="fileInput" accept="image/*" capture="environment" class="d-none">
            <button type="button" class="btn btn-outline-primary w-100 mb-3" id="photoBtn">🖼️ Take / choose a photo</button>

            <form id="manualForm" class="d-flex gap-2" autocomplete="off">
                <input type="text" id="manualInput" class="form-control token-input" placeholder="Paste QR link here" aria-label="QR link">
                <button type="submit" class="btn btn-primary">Go</button>
            </form>
        </div>

        <p class="text-center small mt-3">
            Tip: you can also scan the code with your phone's normal camera app – it will open this site and ask you to sign in.
        </p>

    </div>
</div>

<canvas id="work" class="d-none"></canvas>

<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
<script>
(function () {
    'use strict';

    var viewfinder = document.getElementById('viewfinder');
    var video      = document.getElementById('video');
    var canvas     = document.getElementById('work');
    var ctx        = canvas.getContext('2d', { willReadFrequently: true });
    var statusEl   = document.getElementById('status');
    var startBtn   = document.getElementById('startBtn');
    var stopBtn    = document.getElementById('stopBtn');
    var fileInput  = document.getElementById('fileInput');

    var stream = null, running = false, done = false, detector = null;

    if ('BarcodeDetector' in window) {
        try { detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
    }

    function setStatus(text, cls) {
        statusEl.textContent = text || '';
        statusEl.className = 'scan-status' + (cls ? ' ' + cls : '');
    }

    // Pull the 64-character token out of a scanned link (or a bare token).
    function extractToken(text) {
        if (!text) return null;
        var m = String(text).match(/token=([a-f0-9]{64})/i) || String(text).trim().match(/^([a-f0-9]{64})$/i);
        return m ? m[1].toLowerCase() : null;
    }

    function handleResult(text) {
        if (done) return;
        var token = extractToken(text);
        if (!token) {
            setStatus('That QR code is not a KiddoRewards code. Try another one.', 'err');
            return;
        }
        done = true;
        viewfinder.classList.add('found');
        setStatus('Got it! Opening your reward… 🎉', 'ok');
        if (navigator.vibrate) navigator.vibrate(120);
        stopCamera();
        // scan.php (project root) shows the product and the "Claim" button.
        setTimeout(function () { window.location.href = '../scan.php?token=' + encodeURIComponent(token); }, 450);
    }

    function stopCamera() {
        running = false;
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        video.srcObject = null;
        viewfinder.classList.remove('live');
        startBtn.classList.remove('d-none');
        stopBtn.classList.add('d-none');
    }

    function decodeFrame() {
        if (!running) return;

        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            if (detector) {
                detector.detect(video).then(function (codes) {
                    if (codes && codes.length) handleResult(codes[0].rawValue);
                }).catch(function () {});
            } else if (window.jsQR) {
                var w = video.videoWidth, h = video.videoHeight;
                // Downscale a little for speed on phones.
                var scale = Math.min(1, 640 / Math.max(w, h));
                canvas.width = Math.round(w * scale);
                canvas.height = Math.round(h * scale);
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                var code = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
                if (code && code.data) handleResult(code.data);
            }
        }
        requestAnimationFrame(decodeFrame);
    }

    function startCamera() {
        done = false;
        viewfinder.classList.remove('found');
        setStatus('');

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setStatus('Live camera needs a secure (HTTPS) connection. Use "Take / choose a photo" below instead.', 'err');
            return;
        }

        setStatus('Starting camera…');
        navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 1280 } },
            audio: false
        }).then(function (s) {
            stream = s;
            video.srcObject = s;
            return video.play();
        }).then(function () {
            running = true;
            viewfinder.classList.add('live');
            startBtn.classList.add('d-none');
            stopBtn.classList.remove('d-none');
            setStatus('Looking for a QR code…');
            requestAnimationFrame(decodeFrame);
        }).catch(function (err) {
            stopCamera();
            if (err && err.name === 'NotAllowedError') {
                setStatus('Camera permission was blocked. Allow it in your browser, or use the photo option below.', 'err');
            } else if (err && err.name === 'NotFoundError') {
                setStatus('No camera found on this device. Use the photo option below.', 'err');
            } else {
                setStatus('Could not start the camera. Use the photo option below.', 'err');
            }
        });
    }

    // Decode a photo chosen from the gallery / taken with the camera app.
    function decodeImageFile(file) {
        if (!file) return;
        setStatus('Reading photo…');
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            var max = 1400, scale = Math.min(1, max / Math.max(img.width, img.height));
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);

            var data = ctx.getImageData(0, 0, canvas.width, canvas.height);
            var code = window.jsQR ? jsQR(data.data, data.width, data.height, { inversionAttempts: 'attemptBoth' }) : null;
            if (code && code.data) { done = false; handleResult(code.data); }
            else setStatus('No QR code found in that photo. Try again with the code centred and well lit.', 'err');
        };
        img.onerror = function () { setStatus('Could not open that image.', 'err'); };
        img.src = url;
    }

    startBtn.addEventListener('click', startCamera);
    stopBtn.addEventListener('click', function () { stopCamera(); setStatus(''); });
    document.getElementById('photoBtn').addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () { decodeImageFile(fileInput.files[0]); fileInput.value = ''; });

    document.getElementById('manualForm').addEventListener('submit', function (e) {
        e.preventDefault();
        done = false;
        handleResult(document.getElementById('manualInput').value);
    });

    document.addEventListener('visibilitychange', function () { if (document.hidden && running) stopCamera(); });
    window.addEventListener('pagehide', stopCamera);
})();
</script>

</body>
</html>
