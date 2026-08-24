"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const canvas = document.getElementById("creativeCanvas");
  const previewCanvas = document.getElementById("creativeCanvasPreview");
  const penButton = document.getElementById("drawingPen");
  const highlighterButton = document.getElementById("drawingHighlighter");
  const eraserButton = document.getElementById("drawingEraser");
  const colorInput = document.getElementById("drawingColor");
  const sizeInput = document.getElementById("drawingBrushSize");
  const colorValue = document.getElementById("drawingColorValue");
  const sizeValue = document.getElementById("drawingBrushSizeValue");
  const customColorControl = document.getElementById("customColorControl");
  const colorSwatches = Array.from(document.querySelectorAll(".color-swatch"));
  const sizePresets = Array.from(document.querySelectorAll(".size-preset"));
  const undoButton = document.getElementById("drawingUndo");
  const redoButton = document.getElementById("drawingRedo");
  const clearButton = document.getElementById("drawingClear");
  const finishButton = document.getElementById("finishCreativeJournal");
  const saveForm = document.getElementById("creativeSaveForm");
  const drawingFileInput = document.getElementById("creativeDrawingFile");
  const backgroundInput = document.getElementById("creativeBackgroundKey");
  const saveStatus = document.getElementById("creativeSaveStatus");
  const pagePanelSelection = document.getElementById("pagePanelSelection");

  if (
    !(canvas instanceof HTMLCanvasElement) ||
    !(previewCanvas instanceof HTMLCanvasElement) ||
    !(penButton instanceof HTMLButtonElement) ||
    !(highlighterButton instanceof HTMLButtonElement) ||
    !(eraserButton instanceof HTMLButtonElement) ||
    !(colorInput instanceof HTMLInputElement) ||
    !(sizeInput instanceof HTMLInputElement) ||
    !(colorValue instanceof HTMLOutputElement) ||
    !(sizeValue instanceof HTMLOutputElement) ||
    !(customColorControl instanceof HTMLLabelElement) ||
    !(undoButton instanceof HTMLButtonElement) ||
    !(redoButton instanceof HTMLButtonElement) ||
    !(clearButton instanceof HTMLButtonElement) ||
    !(finishButton instanceof HTMLButtonElement) ||
    !(saveForm instanceof HTMLFormElement) ||
    !(drawingFileInput instanceof HTMLInputElement) ||
    !(backgroundInput instanceof HTMLInputElement) ||
    !(saveStatus instanceof HTMLElement)
  ) {
    return;
  }

  const context = canvas.getContext("2d", { alpha: true });
  const previewContext = previewCanvas.getContext("2d", { alpha: true });
  const baselineCanvas = document.createElement("canvas");
  baselineCanvas.width = canvas.width;
  baselineCanvas.height = canvas.height;
  const baselineContext = baselineCanvas.getContext("2d", { alpha: true });

  if (!context || !previewContext || !baselineContext) {
    return;
  }

  const MAX_HISTORY_ACTIONS = 40;
  const MAX_POINTS_PER_STROKE = 6000;
  const MIN_POINT_DISTANCE = 1.25;
  const MAX_EXPORT_BYTES = 2 * 1024 * 1024;
  const HIGHLIGHTER_DEFAULT_SIZE = 24;
  const HIGHLIGHTER_OPACITY = 0.3;
  const THEME_KEYS = ["plain", "calm", "ocean", "blossom", "dark", "sunny"];
  const STYLE_KEYS = ["blank", "lined", "dotted", "grid"];
  const THEME_IMAGE_URLS = Object.fromEntries(
    THEME_KEYS.map((themeKey) => [
      themeKey,
      `../../assets/images/drawing-themes/${themeKey}.png`,
    ])
  );
  const THEME_PALETTES = {
    plain: ["#fffdf9", "#f8f1e8", "#dccfc2", "rgba(111, 78, 55, 0.08)"],
    calm: ["#fffef9", "#eef3e9", "#a9bba2", "rgba(113, 134, 106, 0.10)"],
    ocean: ["#fcfeff", "#e5f4f9", "#9bc6d8", "rgba(57, 126, 163, 0.08)"],
    blossom: ["#fffdfd", "#faeaf1", "#d8aabd", "rgba(168, 101, 127, 0.08)"],
    dark: ["#30334a", "#202338", "#8580ba", "rgba(178, 172, 235, 0.09)"],
    sunny: ["#fffef8", "#f8edc9", "#d7b86b", "rgba(177, 122, 45, 0.07)"],
  };

  let activeTool = "pen";
  let activePointerId = null;
  let activeStroke = null;
  let history = [];
  let redoHistory = [];
  let hasDrawingContent = false;
  let isSaving = false;
  let saveError = "";
  let themeAdjustedColor = false;
  let hasFlattenedHistory = false;
  let hasUnsavedChanges = false;
  let standardToolSize = Number(sizeInput.value);
  let highlighterToolSize = HIGHLIGHTER_DEFAULT_SIZE;

  const loadThemeImage = (themeKey) => new Promise((resolve) => {
    const image = new Image();
    image.decoding = "async";
    image.addEventListener("load", async () => {
      try {
        if (typeof image.decode === "function") {
          await image.decode();
        }
        resolve(image);
      } catch (error) {
        resolve(null);
      }
    }, { once: true });
    image.addEventListener("error", () => resolve(null), { once: true });
    image.src = THEME_IMAGE_URLS[themeKey];
  });

  const themeImagePromises = new Map(
    THEME_KEYS.map((themeKey) => [themeKey, loadThemeImage(themeKey)])
  );

  const pointFromEvent = (event) => {
    const rect = canvas.getBoundingClientRect();
    return {
      x: (event.clientX - rect.left) * (canvas.width / rect.width),
      y: (event.clientY - rect.top) * (canvas.height / rect.height),
    };
  };

  const applyAction = (target, action) => {
    if (action.type === "clear") {
      target.clearRect(0, 0, target.canvas.width, target.canvas.height);
      return;
    }

    if (action.type !== "stroke" || action.points.length === 0) {
      return;
    }

    target.save();
    target.globalCompositeOperation = action.compositeOperation
      || (action.tool === "eraser" ? "destination-out" : "source-over");
    target.globalAlpha = Number.isFinite(action.opacity) ? action.opacity : 1;
    target.strokeStyle = action.color;
    target.fillStyle = action.color;
    target.lineWidth = action.size;
    target.lineCap = "round";
    target.lineJoin = "round";

    if (action.points.length === 1) {
      target.beginPath();
      target.arc(
        action.points[0].x,
        action.points[0].y,
        action.size / 2,
        0,
        Math.PI * 2
      );
      target.fill();
    } else {
      target.beginPath();
      target.moveTo(action.points[0].x, action.points[0].y);
      for (let index = 1; index < action.points.length; index += 1) {
        target.lineTo(action.points[index].x, action.points[index].y);
      }
      target.stroke();
    }

    target.restore();
  };

  const canvasContainsPixels = () => {
    const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
    for (let index = 3; index < pixels.length; index += 4) {
      if (pixels[index] !== 0) {
        return true;
      }
    }
    return false;
  };

  const updateControls = () => {
    penButton.setAttribute("aria-pressed", String(activeTool === "pen"));
    highlighterButton.setAttribute("aria-pressed", String(activeTool === "highlighter"));
    eraserButton.setAttribute("aria-pressed", String(activeTool === "eraser"));
    canvas.classList.toggle("is-erasing", activeTool === "eraser");
    canvas.classList.toggle("is-highlighting", activeTool === "highlighter");
    undoButton.disabled = history.length === 0;
    redoButton.disabled = redoHistory.length === 0;
    clearButton.disabled = !hasDrawingContent;
    canvas.dataset.hasDrawing = String(hasDrawingContent);

    finishButton.disabled = !hasDrawingContent || isSaving;
    finishButton.dataset.hasDrawing = String(hasDrawingContent);

    if (isSaving) {
      finishButton.textContent = "Saving…";
      saveStatus.textContent = "Saving your creative journal securely…";
    } else {
      finishButton.textContent = "Finish Creative Journal";
      saveStatus.textContent = saveError || (
        hasDrawingContent
          ? "Your creative journal is ready to save."
          : "Add a drawing to enable saving."
      );
    }
  };

  const selectedChoice = (name, prefix, allowedValues) => {
    const selected = document.querySelector(`input[name="${name}"]:checked`);
    if (!(selected instanceof HTMLInputElement) || !selected.id.startsWith(prefix)) {
      return allowedValues[0];
    }

    const value = selected.id.slice(prefix.length);
    return allowedValues.includes(value) ? value : allowedValues[0];
  };

  const updatePagePanelSelection = () => {
    if (!(pagePanelSelection instanceof HTMLElement)) {
      return;
    }

    const themeKey = selectedChoice("paper", "paper-", THEME_KEYS);
    const styleKey = selectedChoice("paper_style", "style-", STYLE_KEYS);
    pagePanelSelection.textContent = `${themeKey[0].toUpperCase()}${themeKey.slice(1)} · ${styleKey[0].toUpperCase()}${styleKey.slice(1)}`;
  };

  const updateColorControls = () => {
    const currentColor = colorInput.value.toLowerCase();
    let matchesPreset = false;

    colorSwatches.forEach((swatch) => {
      const isSelected = swatch instanceof HTMLButtonElement
        && swatch.dataset.color?.toLowerCase() === currentColor;
      swatch.setAttribute("aria-pressed", String(isSelected));
      matchesPreset ||= isSelected;
    });

    customColorControl.classList.toggle("is-selected", !matchesPreset);
    colorValue.value = currentColor.toUpperCase();
  };

  const updateSizeControls = () => {
    const currentSize = Number(sizeInput.value);

    sizePresets.forEach((preset) => {
      const isSelected = preset instanceof HTMLButtonElement
        && Number(preset.dataset.size) === currentSize;
      preset.setAttribute("aria-pressed", String(isSelected));
    });

    sizeValue.value = `${currentSize} px`;
  };

  const drawExportBackground = (target, themeKey, styleKey, themeImage) => {
    const width = target.canvas.width;
    const height = target.canvas.height;
    const palette = THEME_PALETTES[themeKey] || THEME_PALETTES.plain;
    target.drawImage(themeImage, 0, 0, width, height);

    target.save();
    target.strokeStyle = palette[2];
    target.fillStyle = palette[2];

    if (styleKey === "lined") {
      target.globalAlpha = 0.4;
      target.lineWidth = 2;
      for (let y = 64; y < height; y += 64) {
        target.beginPath();
        target.moveTo(0, y);
        target.lineTo(width, y);
        target.stroke();
      }
    } else if (styleKey === "dotted") {
      target.globalAlpha = 0.38;
      for (let y = 48; y < height; y += 48) {
        for (let x = 48; x < width; x += 48) {
          target.beginPath();
          target.arc(x, y, 2.5, 0, Math.PI * 2);
          target.fill();
        }
      }
    } else if (styleKey === "grid") {
      target.globalAlpha = 0.28;
      target.lineWidth = 1.5;
      for (let x = 56; x < width; x += 56) {
        target.beginPath();
        target.moveTo(x, 0);
        target.lineTo(x, height);
        target.stroke();
      }
      for (let y = 56; y < height; y += 56) {
        target.beginPath();
        target.moveTo(0, y);
        target.lineTo(width, y);
        target.stroke();
      }
    }

    target.restore();
  };

  const showSaveError = (message) => {
    isSaving = false;
    saveError = message;
    updateControls();
  };

  const submitComposedDrawing = async () => {
    if (!hasDrawingContent || isSaving) {
      return;
    }

    saveError = "";
    isSaving = true;
    updateControls();

    const themeKey = selectedChoice("paper", "paper-", THEME_KEYS);
    const styleKey = selectedChoice("paper_style", "style-", STYLE_KEYS);
    const themeImagePromise = themeImagePromises.get(themeKey);
    const themeImage = themeImagePromise ? await themeImagePromise : null;
    if (!(themeImage instanceof HTMLImageElement)) {
      showSaveError("The selected background could not be loaded. Please try again.");
      return;
    }

    const exportCanvas = document.createElement("canvas");
    exportCanvas.width = canvas.width;
    exportCanvas.height = canvas.height;
    const exportContext = exportCanvas.getContext("2d", { alpha: false });

    if (!exportContext || typeof exportCanvas.toBlob !== "function") {
      showSaveError("Your browser could not prepare this drawing. Please try again.");
      return;
    }

    drawExportBackground(exportContext, themeKey, styleKey, themeImage);
    exportContext.drawImage(canvas, 0, 0);

    exportCanvas.toBlob((blob) => {
      if (!(blob instanceof Blob) || blob.size < 1) {
        showSaveError("Your browser could not prepare this drawing. Please try again.");
        return;
      }

      if (blob.size > MAX_EXPORT_BYTES) {
        showSaveError("This drawing is too detailed to save. Try simplifying it slightly.");
        return;
      }

      try {
        const drawingFile = new File([blob], "creative-journal.png", {
          type: "image/png",
        });
        const transfer = new DataTransfer();
        transfer.items.add(drawingFile);
        drawingFileInput.files = transfer.files;
        backgroundInput.value = themeKey;
        saveForm.requestSubmit();
      } catch (error) {
        showSaveError("Your browser could not prepare this drawing. Please try again.");
      }
    }, "image/png");
  };

  const redraw = () => {
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.drawImage(baselineCanvas, 0, 0);
    history.forEach((action) => applyAction(context, action));
    hasDrawingContent = canvasContainsPixels();
    updateControls();
  };

  const clearStrokePreview = () => {
    previewContext.clearRect(0, 0, previewCanvas.width, previewCanvas.height);
  };

  const renderHighlighterPreview = () => {
    clearStrokePreview();
    if (activeStroke?.tool === "highlighter") {
      applyAction(previewContext, activeStroke);
    }
  };

  const flattenOldestAction = () => {
    if (history.length <= MAX_HISTORY_ACTIONS) {
      return;
    }

    const oldestAction = history.shift();
    if (oldestAction) {
      applyAction(baselineContext, oldestAction);
      hasFlattenedHistory = true;
    }
  };

  const commitAction = (action) => {
    history.push(action);
    redoHistory = [];
    flattenOldestAction();
    hasUnsavedChanges = true;
    redraw();
  };

  const undo = () => {
    const action = history.pop();
    if (!action) {
      return;
    }

    redoHistory.push(action);
    hasUnsavedChanges = hasFlattenedHistory || history.length > 0;
    redraw();
  };

  const redo = () => {
    const action = redoHistory.pop();
    if (!action) {
      return;
    }

    history.push(action);
    flattenOldestAction();
    hasUnsavedChanges = true;
    redraw();
  };

  const appendPoint = (event) => {
    if (!activeStroke || activeStroke.points.length >= MAX_POINTS_PER_STROKE) {
      return;
    }

    const point = pointFromEvent(event);
    const previousPoint = activeStroke.points[activeStroke.points.length - 1];
    const distance = Math.hypot(point.x - previousPoint.x, point.y - previousPoint.y);

    if (distance < MIN_POINT_DISTANCE) {
      return;
    }

    activeStroke.points.push(point);
    if (activeStroke.tool === "highlighter") {
      return;
    }

    applyAction(context, {
      ...activeStroke,
      points: [previousPoint, point],
    });
  };

  const finishStroke = (event, cancelled = false) => {
    if (activePointerId === null || event.pointerId !== activePointerId) {
      return;
    }

    const completedStroke = activeStroke;
    activePointerId = null;
    activeStroke = null;
    clearStrokePreview();

    if (canvas.hasPointerCapture(event.pointerId)) {
      canvas.releasePointerCapture(event.pointerId);
    }

    if (!cancelled && completedStroke && completedStroke.points.length > 0) {
      commitAction(completedStroke);
    } else {
      redraw();
    }
  };

  const cancelInterruptedStroke = () => {
    if (activePointerId === null) {
      return;
    }

    const pointerId = activePointerId;
    activePointerId = null;
    activeStroke = null;
    clearStrokePreview();
    if (canvas.hasPointerCapture(pointerId)) {
      canvas.releasePointerCapture(pointerId);
    }
    redraw();
  };

  canvas.addEventListener("pointerdown", (event) => {
    if (!event.isPrimary || activePointerId !== null) {
      return;
    }

    event.preventDefault();
    activePointerId = event.pointerId;
    canvas.setPointerCapture(event.pointerId);
    const point = pointFromEvent(event);
    activeStroke = {
      type: "stroke",
      tool: activeTool,
      color: colorInput.value,
      size: Number(sizeInput.value),
      opacity: activeTool === "highlighter" ? HIGHLIGHTER_OPACITY : 1,
      compositeOperation: activeTool === "eraser" ? "destination-out" : "source-over",
      points: [point],
    };
    if (activeTool === "highlighter") {
      renderHighlighterPreview();
    } else {
      applyAction(context, activeStroke);
    }
  });

  canvas.addEventListener("pointermove", (event) => {
    if (event.pointerId !== activePointerId || !activeStroke) {
      return;
    }

    event.preventDefault();
    const events =
      typeof event.getCoalescedEvents === "function"
        ? event.getCoalescedEvents()
        : [event];
    events.forEach(appendPoint);
    if (activeStroke.tool === "highlighter") {
      renderHighlighterPreview();
    }
  });

  canvas.addEventListener("pointerup", (event) => finishStroke(event));
  canvas.addEventListener("pointercancel", (event) => finishStroke(event, true));
  canvas.addEventListener("lostpointercapture", (event) => {
    if (event.pointerId === activePointerId) {
      finishStroke(event, true);
    }
  });
  window.addEventListener("blur", cancelInterruptedStroke);
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      cancelInterruptedStroke();
    }
  });

  const selectDrawingTool = (tool) => {
    if (activeTool === "highlighter") {
      highlighterToolSize = Number(sizeInput.value);
    } else {
      standardToolSize = Number(sizeInput.value);
    }

    activeTool = tool;
    sizeInput.value = String(
      activeTool === "highlighter" ? highlighterToolSize : standardToolSize
    );
    updateSizeControls();
    updateControls();
  };

  penButton.addEventListener("click", () => selectDrawingTool("pen"));

  highlighterButton.addEventListener("click", () => selectDrawingTool("highlighter"));

  eraserButton.addEventListener("click", () => selectDrawingTool("eraser"));

  document.querySelectorAll('input[name="paper"]').forEach((themeChoice) => {
    themeChoice.addEventListener("change", () => {
      if (!(themeChoice instanceof HTMLInputElement) || !themeChoice.checked) {
        return;
      }

      if (themeChoice.id === "paper-dark" && colorInput.value === "#6f4e37") {
        colorInput.value = "#f1eff7";
        themeAdjustedColor = true;
      } else if (themeChoice.id !== "paper-dark" && themeAdjustedColor) {
        colorInput.value = "#6f4e37";
        themeAdjustedColor = false;
      }

      updateColorControls();
      updatePagePanelSelection();
    });
  });

  document.querySelectorAll('input[name="paper_style"]').forEach((styleChoice) => {
    styleChoice.addEventListener("change", updatePagePanelSelection);
  });

  colorSwatches.forEach((swatch) => {
    swatch.addEventListener("click", () => {
      if (!(swatch instanceof HTMLButtonElement) || !swatch.dataset.color) {
        return;
      }

      colorInput.value = swatch.dataset.color;
      themeAdjustedColor = false;
      updateColorControls();
    });
  });

  colorInput.addEventListener("input", () => {
    themeAdjustedColor = false;
    updateColorControls();
  });

  sizePresets.forEach((preset) => {
    preset.addEventListener("click", () => {
      if (!(preset instanceof HTMLButtonElement) || !preset.dataset.size) {
        return;
      }

      sizeInput.value = preset.dataset.size;
      if (activeTool === "highlighter") {
        highlighterToolSize = Number(sizeInput.value);
      } else {
        standardToolSize = Number(sizeInput.value);
      }
      updateSizeControls();
    });
  });

  sizeInput.addEventListener("input", () => {
    if (activeTool === "highlighter") {
      highlighterToolSize = Number(sizeInput.value);
    } else {
      standardToolSize = Number(sizeInput.value);
    }
    updateSizeControls();
  });

  undoButton.addEventListener("click", undo);

  redoButton.addEventListener("click", redo);

  clearButton.addEventListener("click", () => {
    if (
      hasDrawingContent
      && window.confirm("Clear the entire canvas? You can undo this action afterward.")
    ) {
      commitAction({ type: "clear" });
    }
  });

  document.addEventListener("keydown", (event) => {
    const target = event.target;
    const isEditable = target instanceof HTMLElement && (
      target.isContentEditable
      || target instanceof HTMLInputElement
      || target instanceof HTMLTextAreaElement
      || target instanceof HTMLSelectElement
    );

    if (isEditable || activePointerId !== null || !(event.ctrlKey || event.metaKey)) {
      return;
    }

    const key = event.key.toLowerCase();
    if (key === "z") {
      event.preventDefault();
      if (event.shiftKey) {
        redo();
      } else {
        undo();
      }
    } else if (key === "y" && !event.shiftKey) {
      event.preventDefault();
      redo();
    }
  });

  window.addEventListener("beforeunload", (event) => {
    if (!hasUnsavedChanges) {
      return;
    }

    event.preventDefault();
    event.returnValue = "";
  });

  saveForm.addEventListener("submit", () => {
    hasUnsavedChanges = false;
  });

  finishButton.addEventListener("click", submitComposedDrawing);

  updatePagePanelSelection();
  updateColorControls();
  updateSizeControls();
  updateControls();
});
