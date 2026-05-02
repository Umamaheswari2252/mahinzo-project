(function () {
    const chartRegistry = [];
    let resizeTimer = null;

    function roundedRectPath(ctx, x, y, width, height, radius) {
        const safeRadius = Math.max(0, Math.min(radius, width / 2, height / 2));
        ctx.beginPath();
        ctx.moveTo(x, y + height);
        ctx.lineTo(x, y + safeRadius);
        ctx.quadraticCurveTo(x, y, x + safeRadius, y);
        ctx.lineTo(x + width - safeRadius, y);
        ctx.quadraticCurveTo(x + width, y, x + width, y + safeRadius);
        ctx.lineTo(x + width, y + height);
        ctx.closePath();
    }

    function configureCanvas(canvas) {
        const ratio = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        const width = Math.max(280, Math.round(rect.width || canvas.parentElement.clientWidth || 280));
        const height = Math.max(220, Math.round(rect.height || canvas.parentElement.clientHeight || 220));

        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);

        const ctx = canvas.getContext('2d');
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, width, height);

        return { ctx, width, height };
    }

    function drawBarChart(canvas, config) {
        const state = configureCanvas(canvas);
        const ctx = state.ctx;
        const width = state.width;
        const height = state.height;

        const labels = Array.isArray(config.labels) ? config.labels : [];
        const values = Array.isArray(config.values) ? config.values : [];
        const colors = Array.isArray(config.colors) && config.colors.length ? config.colors : ['#7c3aed'];
        const maxValue = Math.max(1, ...values, config.maxValue || 0);
        const padding = { top: 24, right: 16, bottom: 56, left: 52 };
        const chartWidth = width - padding.left - padding.right;
        const chartHeight = height - padding.top - padding.bottom;
        const gridCount = 4;

        ctx.font = '12px "Times New Roman"';
        ctx.textBaseline = 'middle';

        for (let i = 0; i <= gridCount; i += 1) {
            const y = padding.top + (chartHeight / gridCount) * i;
            const tickValue = Math.round(maxValue - (maxValue / gridCount) * i);

            ctx.strokeStyle = config.gridColor || 'rgba(15, 23, 42, 0.08)';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(padding.left, y);
            ctx.lineTo(width - padding.right, y);
            ctx.stroke();

            ctx.fillStyle = config.textColor || '#5e6c7d';
            ctx.textAlign = 'right';
            ctx.fillText(String(tickValue), padding.left - 8, y);
        }

        if (!labels.length) {
            return;
        }

        const slotWidth = chartWidth / labels.length;
        const barWidth = Math.min(56, slotWidth * 0.62);

        labels.forEach(function (label, index) {
            const value = Number(values[index] || 0);
            const rawHeight = (value / maxValue) * chartHeight;
            const scaledHeight = value > 0 ? Math.max(18, rawHeight) : 0;
            const x = padding.left + index * slotWidth + (slotWidth - barWidth) / 2;
            const y = padding.top + chartHeight - scaledHeight;

            if (scaledHeight > 0) {
                ctx.fillStyle = colors[index % colors.length];
                roundedRectPath(ctx, x, y, barWidth, scaledHeight, 14);
                ctx.fill();
            }

            ctx.textAlign = 'center';
            ctx.font = '700 13px "Times New Roman"';
            if (scaledHeight > 22) {
                ctx.fillStyle = '#ffffff';
                ctx.fillText(String(value), x + barWidth / 2, y + 16);
            } else {
                ctx.fillStyle = config.textStrong || '#132238';
                ctx.fillText(String(value), x + barWidth / 2, y - 10);
            }

            ctx.fillStyle = config.textStrong || '#132238';
            ctx.font = '700 12px "Times New Roman"';
            ctx.fillText(label, x + barWidth / 2, height - 24);
        });
    }

    function drawDoughnutChart(canvas, config) {
        const state = configureCanvas(canvas);
        const ctx = state.ctx;
        const width = state.width;
        const height = state.height;

        const labels = Array.isArray(config.labels) ? config.labels : [];
        const values = Array.isArray(config.values) ? config.values : [];
        const colors = Array.isArray(config.colors) && config.colors.length ? config.colors : ['#5b21b6'];
        const total = Math.max(0, values.reduce(function (sum, value) { return sum + Number(value || 0); }, 0));
        const centerX = width / 2;
        const centerY = height / 2 - 8;
        const radius = Math.min(width, height) * 0.28;
        const innerRadius = radius * (typeof config.cutoutRatio === 'number' ? config.cutoutRatio : 0.62);

        if (total <= 0) {
            ctx.fillStyle = config.textColor || '#5e6c7d';
            ctx.font = '14px "Times New Roman"';
            ctx.textAlign = 'center';
            ctx.fillText('No data available', centerX, centerY);
            if (config.legendElement) {
                config.legendElement.innerHTML = '';
            }
            return;
        }

        let startAngle = -Math.PI / 2;
        values.forEach(function (value, index) {
            const sliceValue = Number(value || 0);
            if (sliceValue <= 0) {
                return;
            }

            const sliceAngle = (sliceValue / total) * Math.PI * 2;
            const endAngle = startAngle + sliceAngle;

            ctx.beginPath();
            ctx.moveTo(centerX, centerY);
            ctx.arc(centerX, centerY, radius, startAngle, endAngle);
            ctx.closePath();
            ctx.fillStyle = colors[index % colors.length];
            ctx.fill();

            startAngle = endAngle;
        });

        ctx.globalCompositeOperation = 'destination-out';
        ctx.beginPath();
        ctx.arc(centerX, centerY, innerRadius, 0, Math.PI * 2);
        ctx.fill();
        ctx.globalCompositeOperation = 'source-over';

        ctx.fillStyle = config.textMuted || '#66778a';
        ctx.font = '12px "Times New Roman"';
        ctx.textAlign = 'center';
        ctx.fillText(config.centerLabel || 'Total', centerX, centerY - 8);

        ctx.fillStyle = config.textStrong || '#132238';
        ctx.font = '700 28px "Times New Roman"';
        ctx.fillText(String(total), centerX, centerY + 18);

        if (config.legendElement) {
            config.legendElement.innerHTML = labels.map(function (label, index) {
                const value = Number(values[index] || 0);
                const color = colors[index % colors.length];
                return '<div class="chart-legend-item"><span class="chart-legend-swatch" style="background:' + color + ';"></span><span class="chart-legend-label">' + label + '</span><span class="chart-legend-value">' + value + '</span></div>';
            }).join('');
        }
    }

    function registerRenderer(renderFn) {
        chartRegistry.push(renderFn);
        renderFn();
    }

    window.addEventListener('resize', function () {
        if (resizeTimer) {
            window.clearTimeout(resizeTimer);
        }
        resizeTimer = window.setTimeout(function () {
            chartRegistry.forEach(function (renderFn) {
                renderFn();
            });
        }, 120);
    });

    window.MahinzoDashboardCharts = {
        renderBarChart: function (canvas, config) {
            registerRenderer(function () {
                drawBarChart(canvas, config);
            });
        },
        renderDoughnutChart: function (canvas, config) {
            registerRenderer(function () {
                drawDoughnutChart(canvas, config);
            });
        }
    };
})();
