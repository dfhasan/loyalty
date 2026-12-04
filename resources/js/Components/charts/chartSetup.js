import {
    BarElement, CategoryScale, Chart, Filler, LinearScale, LineElement, PointElement, Tooltip,
} from 'chart.js';

Chart.register(CategoryScale, LinearScale, PointElement, LineElement, BarElement, Filler, Tooltip);

/** Read chart tokens from CSS variables so charts follow the theme. */
export function chartTokens() {
    const css = getComputedStyle(document.documentElement);
    const v = (name, fallback) => css.getPropertyValue(name).trim() || fallback;
    return {
        series: [v('--chart-series-1', '#257de0'), v('--chart-series-2', '#f47230')],
        grid: v('--chart-grid', '#eef0f3'),
        axis: v('--chart-axis', '#64748b'),
        text: v('--chart-text', '#0f172a'),
        surface: v('--chart-surface', '#ffffff'),
        font: getComputedStyle(document.body).fontFamily,
        // Tajawal reads small; Arabic axis labels get a larger size.
        tick: document.documentElement.lang === 'ar' ? 13 : 11,
    };
}

/** Shared scales and tooltip: recessive grid, one y-axis from zero, x mirrored in RTL. */
export function baseOptions(tokens, rtl) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 250 },
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 4 } },
        plugins: {
            legend: { display: false },
            tooltip: {
                rtl,
                backgroundColor: tokens.text,
                titleColor: tokens.surface,
                bodyColor: tokens.surface,
                padding: 10,
                cornerRadius: 8,
                boxPadding: 4,
                usePointStyle: true,
                titleFont: { family: tokens.font, weight: '600' },
                bodyFont: { family: tokens.font },
            },
        },
        scales: {
            x: {
                reverse: rtl,
                grid: { display: false },
                border: { color: tokens.grid },
                ticks: { color: tokens.axis, font: { family: tokens.font, size: tokens.tick }, maxRotation: 0, autoSkip: true, maxTicksLimit: window.innerWidth < 640 ? 4 : 8 },
            },
            y: {
                position: rtl ? 'right' : 'left',
                beginAtZero: true,
                grid: { color: tokens.grid },
                border: { display: false },
                ticks: { color: tokens.axis, font: { family: tokens.font, size: tokens.tick }, precision: 0, maxTicksLimit: 5 },
            },
        },
    };
}
