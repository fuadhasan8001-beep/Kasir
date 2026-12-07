// Livewire 4 provides Alpine for the interactive application components.

initializeDashboardFlame();

let purchaseAudioContext;
let purchaseToastTimer;

const recentPurchaseToast = document.getElementById('purchase-success-toast');

if (recentPurchaseToast?.classList.contains('is-visible')) {
    schedulePurchaseToastDismiss(recentPurchaseToast);
}

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-purchase-submit]')) {
        return;
    }

    const AudioContextClass = window.AudioContext || window.webkitAudioContext;

    if (!AudioContextClass) {
        return;
    }

    purchaseAudioContext ??= new AudioContextClass();
    purchaseAudioContext.resume().catch(() => {});
}, true);

window.addEventListener('purchase-added', (event) => {
    showPurchaseToast(event.detail.message || 'Pesanan berhasil ditambahkan ke keranjang.', 'added');
});

window.addEventListener('purchase-completed', (event) => {
    showPurchaseToast(event.detail.message || 'Pembayaran berhasil disimpan.', 'completed');
});

function showPurchaseToast(messageText, type) {
    const toast = document.getElementById('purchase-success-toast');
    const message = document.getElementById('purchase-success-message');
    const title = document.getElementById('purchase-success-title');

    if (toast && message) {
        message.textContent = messageText;
        toast.classList.toggle('is-added', type === 'added');
        toast.classList.toggle('is-completed', type === 'completed');
        if (title) {
            title.textContent = type === 'completed' ? 'Transaksi berhasil!' : 'Pesanan berhasil!';
        }
        toast.classList.add('is-visible');
        toast.setAttribute('aria-hidden', 'false');
        schedulePurchaseToastDismiss(toast);
    }

    playPurchaseChime();
}

function schedulePurchaseToastDismiss(toast) {
    window.clearTimeout(purchaseToastTimer);
    purchaseToastTimer = window.setTimeout(() => {
        toast.classList.remove('is-visible');
        toast.setAttribute('aria-hidden', 'true');
    }, 7000);
}

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-dismiss-purchase-toast]')) {
        return;
    }

    const toast = document.getElementById('purchase-success-toast');

    if (toast) {
        toast.classList.remove('is-visible');
        toast.setAttribute('aria-hidden', 'true');
    }
    window.clearTimeout(purchaseToastTimer);
});

function playPurchaseChime() {
    if (!purchaseAudioContext || purchaseAudioContext.state !== 'running') {
        return;
    }

    const startTime = purchaseAudioContext.currentTime + 0.02;

    [880, 1318.5].forEach((frequency, index) => {
        const oscillator = purchaseAudioContext.createOscillator();
        const gain = purchaseAudioContext.createGain();
        const noteStart = startTime + index * 0.12;

        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, noteStart);
        gain.gain.setValueAtTime(0.0001, noteStart);
        gain.gain.exponentialRampToValueAtTime(0.16, noteStart + 0.025);
        gain.gain.exponentialRampToValueAtTime(0.0001, noteStart + 0.28);
        oscillator.connect(gain);
        gain.connect(purchaseAudioContext.destination);
        oscillator.start(noteStart);
        oscillator.stop(noteStart + 0.3);
    });
}

function initializeDashboardFlame() {
    const canvas = document.querySelector('[data-dashboard-flame]');
    const context = canvas?.getContext('2d', { alpha: true });

    if (!canvas || !context) {
        return;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const flameColors = ['#4c1d95', '#6d28d9', '#8b5cf6', '#c4b5fd'];
    const particles = [];
    const smoke = [];
    let width = 0;
    let height = 0;
    let frame = 0;
    let lastFrameTime = 0;
    let elapsed = 0;
    let visible = true;

    const random = (minimum, maximum) => minimum + Math.random() * (maximum - minimum);

    function resizeCanvas() {
        const bounds = canvas.getBoundingClientRect();
        const pixelRatio = Math.min(window.devicePixelRatio || 1, 1.5);

        width = bounds.width;
        height = bounds.height;
        canvas.width = Math.max(1, Math.round(width * pixelRatio));
        canvas.height = Math.max(1, Math.round(height * pixelRatio));
        context.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
        particles.length = 0;
        smoke.length = 0;

        for (let index = 0; index < 24; index++) {
            particles.push(createParticle(true));
        }

        for (let index = 0; index < 8; index++) {
            smoke.push(createSmoke(true));
        }
    }

    function createParticle(initial = false) {
        return {
            x: random(width * 0.42, width * 0.96),
            y: initial ? random(height * 0.4, height * 0.95) : height * random(0.72, 0.96),
            size: random(0.8, 2.6),
            speed: random(13, 38),
            drift: random(-13, 13),
            life: initial ? random(0.1, 1) : 0,
            duration: random(1.1, 2.8),
            hue: random(255, 275),
        };
    }

    function createSmoke(initial = false) {
        return {
            x: random(width * 0.48, width * 0.93),
            y: initial ? random(height * 0.2, height * 0.8) : height * 0.76,
            size: random(13, 32),
            speed: random(5, 12),
            drift: random(-10, 10),
            opacity: random(0.025, 0.09),
            life: initial ? random(0, 1) : 0,
            duration: random(4, 8),
        };
    }

    function drawSteel(time) {
        const centerX = width * 0.78;
        const baseY = height * 0.88;
        const glow = 0.55 + Math.sin(time * 0.0011) * 0.2;

        context.save();
        context.shadowColor = `rgba(139, 92, 246, ${glow})`;
        context.shadowBlur = 25 + Math.sin(time * 0.0014) * 8;
        context.lineWidth = 5;
        context.strokeStyle = 'rgba(218, 216, 230, .86)';

        for (let row = 0; row < 3; row++) {
            const offsetY = row * 14;

            context.beginPath();
            context.moveTo(centerX - 110, baseY - 72 + offsetY);
            for (let bar = 0; bar < 5; bar++) {
                const x = centerX - 95 + bar * 48;
                context.lineTo(x, baseY - 48 + offsetY);
                context.quadraticCurveTo(x + 13, baseY - 37 + offsetY, x + 25, baseY - 49 + offsetY);
                context.lineTo(x + 45, baseY - 70 + offsetY);
            }
            context.stroke();
        }

        context.lineWidth = 2;
        context.strokeStyle = 'rgba(255, 255, 255, .42)';
        context.shadowBlur = 0;
        for (let bar = 0; bar < 7; bar++) {
            const x = centerX - 130 + bar * 42;
            context.beginPath();
            context.moveTo(x, baseY - 96);
            context.lineTo(x + 42, baseY - 24);
            context.stroke();
        }
        context.restore();
    }

    function drawSmoke(delta) {
        smoke.forEach((cloud, index) => {
            cloud.life += delta / cloud.duration;
            cloud.y -= cloud.speed * delta;
            cloud.x += Math.sin(elapsed * 0.7 + index) * cloud.drift * delta;

            const fade = Math.sin(Math.min(1, cloud.life) * Math.PI) * cloud.opacity;
            const gradient = context.createRadialGradient(cloud.x, cloud.y, 1, cloud.x, cloud.y, cloud.size);
            gradient.addColorStop(0, `rgba(76, 29, 149, ${fade})`);
            gradient.addColorStop(1, 'rgba(76, 29, 149, 0)');
            context.fillStyle = gradient;
            context.beginPath();
            context.ellipse(cloud.x, cloud.y, cloud.size * 0.8, cloud.size * 1.25, 0, 0, Math.PI * 2);
            context.fill();

            if (cloud.life >= 1) {
                smoke[index] = createSmoke();
            }
        });
    }

    function drawFlames(time) {
        const baseY = height * 0.96;
        const centerX = width * 0.75;
        const flameWidth = Math.min(width * 0.46, 250);
        const pulse = 0.85 + Math.sin(time * 0.004) * 0.08;

        context.save();
        context.globalCompositeOperation = 'screen';
        context.shadowColor = 'rgba(139, 92, 246, .82)';
        context.shadowBlur = 33 * pulse;

        for (let flame = 0; flame < 5; flame++) {
            const phase = time * (0.0022 + flame * 0.0002) + flame * 1.6;
            const sway = Math.sin(phase) * 18;
            const tipX = centerX + (flame - 2) * flameWidth * 0.12 + sway;
            const tipY = baseY - height * (0.39 + 0.12 * (0.5 + Math.sin(phase * 1.3) * 0.5));
            const halfWidth = flameWidth * (0.1 + (flame % 2) * 0.025);
            const gradient = context.createLinearGradient(tipX, tipY, tipX, baseY);
            gradient.addColorStop(0, flameColors[3]);
            gradient.addColorStop(0.35, flameColors[2]);
            gradient.addColorStop(0.72, flameColors[1]);
            gradient.addColorStop(1, 'rgba(76, 29, 149, .02)');

            context.fillStyle = gradient;
            context.beginPath();
            context.moveTo(tipX, tipY);
            context.bezierCurveTo(tipX - halfWidth * 0.15, tipY + height * 0.17, tipX - halfWidth * 1.25 + sway, baseY - height * 0.2, tipX - halfWidth, baseY);
            context.lineTo(tipX + halfWidth, baseY);
            context.bezierCurveTo(tipX + halfWidth * 1.3 - sway, baseY - height * 0.24, tipX + halfWidth * 0.18, tipY + height * 0.16, tipX, tipY);
            context.closePath();
            context.fill();
        }
        context.restore();
    }

    function drawParticles(delta) {
        particles.forEach((particle, index) => {
            particle.life += delta / particle.duration;
            particle.y -= particle.speed * delta;
            particle.x += (particle.drift + Math.sin(elapsed * 2 + index) * 5) * delta;
            const opacity = Math.sin(Math.min(1, particle.life) * Math.PI) * 0.85;

            context.beginPath();
            context.fillStyle = `hsla(${particle.hue}, 92%, 76%, ${opacity})`;
            context.shadowColor = `hsla(${particle.hue}, 92%, 72%, ${opacity})`;
            context.shadowBlur = 9;
            context.arc(particle.x, particle.y, particle.size, 0, Math.PI * 2);
            context.fill();
            context.shadowBlur = 0;

            if (particle.life >= 1 || particle.y < height * 0.22) {
                particles[index] = createParticle();
            }
        });
    }

    function render(timestamp, animate = true) {
        context.clearRect(0, 0, width, height);
        const time = animate ? timestamp : 0;
        const delta = animate ? Math.min((timestamp - lastFrameTime) / 1000 || 0, 0.04) : 0;
        elapsed += delta;
        lastFrameTime = timestamp;

        const glow = context.createRadialGradient(width * 0.76, height * 0.83, 0, width * 0.76, height * 0.83, height * 0.6);
        glow.addColorStop(0, `rgba(124, 58, 237, ${0.12 + Math.sin(time * 0.001) * 0.035})`);
        glow.addColorStop(1, 'rgba(124, 58, 237, 0)');
        context.fillStyle = glow;
        context.fillRect(0, 0, width, height);

        drawSmoke(delta);
        drawSteel(time);
        drawFlames(time);
        drawParticles(delta);
    }

    function animate(timestamp) {
        frame = 0;

        if (!visible || document.hidden || reducedMotion.matches) {
            return;
        }

        if (timestamp - lastFrameTime < 1000 / 30) {
            frame = window.requestAnimationFrame(animate);
            return;
        }

        render(timestamp);
        frame = window.requestAnimationFrame(animate);
    }

    function stopAnimation() {
        if (frame) {
            window.cancelAnimationFrame(frame);
            frame = 0;
        }
    }

    function updateAnimationState() {
        stopAnimation();
        if (reducedMotion.matches) {
            render(0, false);
        } else if (visible && !document.hidden) {
            lastFrameTime = performance.now();
            frame = window.requestAnimationFrame(animate);
        }
    }

    const observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        updateAnimationState();
    }, { threshold: 0.05 });

    observer.observe(canvas);
    new ResizeObserver(resizeCanvas).observe(canvas);
    document.addEventListener('visibilitychange', updateAnimationState);
    reducedMotion.addEventListener('change', updateAnimationState);
    resizeCanvas();
    updateAnimationState();
}
