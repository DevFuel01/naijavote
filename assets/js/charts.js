/**
 * NaijaVote Reusable Chart.js Visualization Helpers
 */
(function () {
    'use strict';

    const chartRegistry = new Map();

    function getThemeColors() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            text: isDark ? '#CBD5E1' : '#334155',
            grid: isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(15, 23, 42, 0.08)',
            border: isDark ? '#111827' : '#FFFFFF'
        };
    }

    function destroyChart(canvasId) {
        if (chartRegistry.has(canvasId)) {
            chartRegistry.get(canvasId).destroy();
            chartRegistry.delete(canvasId);
        }
    }

    function renderBarChart(canvasId, options) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') {
            return null;
        }

        destroyChart(canvasId);

        const theme = getThemeColors();
        const horizontal = Boolean(options.horizontal);

        const chart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: options.labels || [],
                datasets: [{
                    label: options.datasetLabel || 'Votes',
                    data: options.values || [],
                    backgroundColor: options.colors || '#2563EB',
                    borderRadius: 6,
                    borderSkipped: false,
                    maxBarThickness: horizontal ? 28 : 42
                }]
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const val = horizontal ? ctx.parsed.x : ctx.parsed.y;
                                return ' ' + Number(val || 0).toLocaleString('en-US') + ' votes';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: horizontal ? theme.grid : 'transparent'
                        },
                        ticks: {
                            color: theme.text,
                            precision: 0
                        }
                    },
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: horizontal ? 'transparent' : theme.grid
                        },
                        ticks: {
                            color: theme.text,
                            precision: 0
                        }
                    }
                }
            }
        });

        chartRegistry.set(canvasId, chart);
        return chart;
    }

    function renderDoughnutChart(canvasId, options) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') {
            return null;
        }

        destroyChart(canvasId);

        const theme = getThemeColors();
        const values = options.values || [];
        const total = values.reduce(function (acc, val) {
            return acc + Number(val || 0);
        }, 0);

        const chart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: options.labels || [],
                datasets: [{
                    data: values,
                    backgroundColor: options.colors || ['#2563EB', '#16A34A', '#D97706'],
                    borderColor: theme.border,
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: theme.text,
                            usePointStyle: true,
                            padding: 14,
                            boxWidth: 10
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const val = Number(ctx.parsed || 0);
                                const pct = total > 0 ? ((val / total) * 100).toFixed(2) : '0.00';
                                return ' ' + ctx.label + ': ' + val.toLocaleString('en-US') + ' (' + pct + '%)';
                            }
                        }
                    }
                }
            }
        });

        chartRegistry.set(canvasId, chart);
        return chart;
    }

    // Automatically refresh existing chart colors on theme toggle
    document.addEventListener('naijavote:themechange', function () {
        const theme = getThemeColors();
        chartRegistry.forEach(function (chart) {
            if (chart.config.type === 'doughnut') {
                chart.data.datasets.forEach(function (ds) {
                    ds.borderColor = theme.border;
                });
                if (chart.options.plugins && chart.options.plugins.legend && chart.options.plugins.legend.labels) {
                    chart.options.plugins.legend.labels.color = theme.text;
                }
            } else if (chart.options.scales) {
                ['x', 'y'].forEach(function (axis) {
                    if (chart.options.scales[axis]) {
                        if (chart.options.scales[axis].ticks) {
                            chart.options.scales[axis].ticks.color = theme.text;
                        }
                        if (chart.options.scales[axis].grid && chart.options.scales[axis].grid.color !== 'transparent') {
                            chart.options.scales[axis].grid.color = theme.grid;
                        }
                    }
                });
            }
            chart.update();
        });
    });

    window.NaijaVoteCharts = {
        renderBarChart: renderBarChart,
        renderDoughnutChart: renderDoughnutChart,
        destroyChart: destroyChart
    };
})();
