/* ==========================
   EMOTIONAL PATTERN CHART
========================== */

const emotionChartCanvas = document.querySelector("#emotion-pattern-chart");
const emotionPatternData = document.querySelector("#emotion-pattern-data");

if (emotionChartCanvas && typeof Chart === "undefined") {
    emotionChartCanvas.parentElement.hidden = true;
}

if (emotionChartCanvas && emotionPatternData && typeof Chart !== "undefined") {
    try {
        const timeline = JSON.parse(emotionPatternData.textContent);
        const entries = Object.entries(timeline);

        if (entries.length > 0) {
            const emotionDisplay = {
                Angry: { position: 0, emoji: "😡" },
                Sad: { position: 1, emoji: "😢" },
                Anxious: { position: 2, emoji: "😰" },
                Neutral: { position: 3, emoji: "😐" },
                Calm: { position: 4, emoji: "😌" },
                Happy: { position: 5, emoji: "😊" }
            };

            const fallbackEmotion = emotionDisplay.Neutral;
            const dates = entries.map(([date]) => date);
            const moods = entries.map(([, mood]) => mood);
            const visualPositions = moods.map(mood => {
                return (emotionDisplay[mood] || fallbackEmotion).position;
            });
            const pointColors = moods.map(mood => {
                const colors = {
                    Happy: "#6bcb77",
                    Calm: "#48c9b0",
                    Sad: "#5dade2",
                    Anxious: "#f5b041",
                    Angry: "#ec7063",
                    Neutral: "#a9988c"
                };

                return colors[mood] || colors.Neutral;
            });

            const formatDate = date => {
                return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
                    month: "short",
                    day: "numeric"
                });
            };

            new Chart(emotionChartCanvas, {
                type: "line",
                data: {
                    labels: dates.map(formatDate),
                    datasets: [{
                        data: visualPositions,
                        borderColor: "#b87945",
                        backgroundColor: "rgba(197, 139, 85, 0.14)",
                        pointBackgroundColor: pointColors,
                        pointBorderColor: "#fffdf9",
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: "index",
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            displayColors: false,
                            backgroundColor: "#3e3028",
                            titleFont: {
                                family: "Poppins"
                            },
                            bodyFont: {
                                family: "Poppins"
                            },
                            callbacks: {
                                title: tooltipItems => {
                                    return formatDate(dates[tooltipItems[0].dataIndex]);
                                },
                                label: context => {
                                    const mood = moods[context.dataIndex];
                                    const display = emotionDisplay[mood] || fallbackEmotion;

                                    return `${display.emoji} ${mood}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                color: "#8c6e56",
                                font: {
                                    family: "Poppins",
                                    size: 11
                                },
                                maxRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: window.innerWidth <= 480 ? 5 : 9
                            }
                        },
                        y: {
                            min: 0,
                            max: 5,
                            grid: {
                                color: "rgba(238, 226, 216, 0.8)"
                            },
                            ticks: {
                                stepSize: 1,
                                color: "#8c6e56",
                                font: {
                                    family: "Poppins",
                                    size: 11
                                },
                                callback: value => {
                                    const labels = [
                                        "😡 Angry",
                                        "😢 Sad",
                                        "😰 Anxious",
                                        "😐 Neutral",
                                        "😌 Calm",
                                        "😊 Happy"
                                    ];

                                    return labels[value] || "";
                                }
                            }
                        }
                    }
                }
            });
        }
    } catch (error) {
        emotionChartCanvas.parentElement.hidden = true;
    }
}
