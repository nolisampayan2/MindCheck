"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const canvas = document.getElementById("creativeCanvas");
  const previewCanvas = document.getElementById("creativeCanvasPreview");
  const penButton = document.getElementById("drawingPen");
  const highlighterButton = document.getElementById("drawingHighlighter");
  const eraserButton = document.getElementById("drawingEraser");
  const shapesButton = document.getElementById("drawingShapes");
  const textButton = document.getElementById("drawingText");
  const stickersButton = document.getElementById("drawingStickers");
  const shapeSettings = document.getElementById("drawingShapeSettings");
  const shapePresets = Array.from(document.querySelectorAll(".shape-preset"));
  const textSettings = document.getElementById("drawingTextSettings");
  const textEntry = document.getElementById("drawingTextEntry");
  const textInput = document.getElementById("drawingTextInput");
  const textCount = document.getElementById("drawingTextCount");
  const textError = document.getElementById("drawingTextError");
  const textPlacementStatus = document.getElementById("drawingTextPlacementStatus");
  const textConfirmButton = document.getElementById("drawingTextConfirm");
  const textCancelButton = document.getElementById("drawingTextCancel");
  const textSizePresets = Array.from(document.querySelectorAll(".text-size-preset"));
  const stickerSettings = document.getElementById("drawingStickerSettings");
  const stickerPresets = Array.from(document.querySelectorAll(".sticker-preset"));
  const stickerSizePresets = Array.from(document.querySelectorAll(".sticker-size-preset"));
  const strokeSizeSettings = document.getElementById("drawingStrokeSizeSettings");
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
  const backgroundInput = document.getElementById("creativeBackgroundKey");
  const saveStatus = document.getElementById("creativeSaveStatus");
  const pagePanelSelection = document.getElementById("pagePanelSelection");
  const clearCanvasDialog = document.getElementById("clearCanvasDialog");
  const clearCanvasCancel = document.getElementById("clearCanvasCancel");
  const clearCanvasConfirm = document.getElementById("clearCanvasConfirm");
  const unsavedDrawingDialog = document.getElementById("unsavedDrawingDialog");
  const unsavedDrawingCancel = document.getElementById("unsavedDrawingCancel");
  const unsavedDrawingConfirm = document.getElementById("unsavedDrawingConfirm");
  const logoutForm = document.querySelector(".student-navbar__logout-form");
  const editorInputControls = Array.from(document.querySelectorAll(
    ".paper-choice-input, .tool-panel button, .tool-panel input, .tool-panel textarea"
  ));

  if (
    !(canvas instanceof HTMLCanvasElement) ||
    !(previewCanvas instanceof HTMLCanvasElement) ||
    !(penButton instanceof HTMLButtonElement) ||
    !(highlighterButton instanceof HTMLButtonElement) ||
    !(eraserButton instanceof HTMLButtonElement) ||
    !(shapesButton instanceof HTMLButtonElement) ||
    !(textButton instanceof HTMLButtonElement) ||
    !(stickersButton instanceof HTMLButtonElement) ||
    !(shapeSettings instanceof HTMLElement) ||
    !(textSettings instanceof HTMLElement) ||
    !(textEntry instanceof HTMLElement) ||
    !(textInput instanceof HTMLTextAreaElement) ||
    !(textCount instanceof HTMLElement) ||
    !(textError instanceof HTMLElement) ||
    !(textPlacementStatus instanceof HTMLElement) ||
    !(textConfirmButton instanceof HTMLButtonElement) ||
    !(textCancelButton instanceof HTMLButtonElement) ||
    !(stickerSettings instanceof HTMLElement) ||
    !(strokeSizeSettings instanceof HTMLElement) ||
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
    !(backgroundInput instanceof HTMLInputElement) ||
    !(saveStatus instanceof HTMLElement) ||
    !(clearCanvasDialog instanceof HTMLDialogElement) ||
    !(clearCanvasCancel instanceof HTMLButtonElement) ||
    !(clearCanvasConfirm instanceof HTMLButtonElement) ||
    !(unsavedDrawingDialog instanceof HTMLDialogElement) ||
    !(unsavedDrawingCancel instanceof HTMLButtonElement) ||
    !(unsavedDrawingConfirm instanceof HTMLButtonElement)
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
  const MAX_SOURCE_EXPORT_BYTES = 4 * 1024 * 1024;
  const HIGHLIGHTER_DEFAULT_SIZE = 24;
  const HIGHLIGHTER_OPACITY = 0.3;
  const MIN_SHAPE_SIZE = 16;
  const TEXT_MAX_LENGTH = 150;
  const TEXT_FONT_FAMILY = "Arial, sans-serif";
  const TEXT_FONT_STYLE = "normal";
  const TEXT_MARGIN = 32;
  const TEXT_MIN_WIDTH = 240;
  const TEXT_MAX_WIDTH = 720;
  const STICKER_KEYS = [
    "heart", "star", "flower", "leaf", "cloud", "sun", "sparkles", "smiley",
  ];
  const STICKER_EDGE_PADDING = 6;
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
  let activeShape = null;
  let activeShapeKind = "line";
  let pendingTextPlacement = null;
  let activeTextSize = 40;
  let activeStickerKind = "heart";
  let activeStickerSize = 120;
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
  let clearDialogReturnFocus = null;
  let navigationReturnFocus = null;
  let pendingNavigation = null;
  let confirmedInternalNavigation = false;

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

  const wrapCanvasText = (target, text, maxWidth) => {
    const lines = [];
    const paragraphs = text.split("\n");

    paragraphs.forEach((paragraph) => {
      if (paragraph === "") {
        lines.push("");
        return;
      }

      let line = "";
      for (const character of paragraph) {
        const candidate = line + character;
        if (line !== "" && target.measureText(candidate).width > maxWidth) {
          const breakIndex = line.lastIndexOf(" ");
          if (breakIndex > 0) {
            lines.push(line.slice(0, breakIndex).trimEnd());
            line = line.slice(breakIndex + 1) + character;
          } else {
            lines.push(line);
            line = character;
          }
        } else {
          line = candidate;
        }
      }
      lines.push(line.trimEnd());
    });

    return lines;
  };

  const traceStickerStar = (target, points, outerRadius, innerRadius) => {
    for (let index = 0; index < points * 2; index += 1) {
      const angle = (-Math.PI / 2) + (index * Math.PI / points);
      const radius = index % 2 === 0 ? outerRadius : innerRadius;
      const x = Math.cos(angle) * radius;
      const y = Math.sin(angle) * radius;
      if (index === 0) {
        target.moveTo(x, y);
      } else {
        target.lineTo(x, y);
      }
    }
    target.closePath();
  };

  const traceSparkle = (target, x, y, radius) => {
    target.moveTo(x, y - radius);
    target.quadraticCurveTo(x + (radius * 0.18), y - (radius * 0.18), x + radius, y);
    target.quadraticCurveTo(x + (radius * 0.18), y + (radius * 0.18), x, y + radius);
    target.quadraticCurveTo(x - (radius * 0.18), y + (radius * 0.18), x - radius, y);
    target.quadraticCurveTo(x - (radius * 0.18), y - (radius * 0.18), x, y - radius);
    target.closePath();
  };

  const drawSticker = (target, action) => {
    if (!STICKER_KEYS.includes(action.sticker)) {
      return;
    }

    const size = action.size;
    const half = size / 2;
    const lineWidth = Math.max(3, size * 0.055);
    target.save();
    target.translate(action.x, action.y);
    target.strokeStyle = action.color;
    target.fillStyle = action.color;
    target.lineWidth = lineWidth;
    target.lineCap = "round";
    target.lineJoin = "round";

    if (action.sticker === "heart") {
      target.beginPath();
      target.moveTo(0, half * 0.78);
      target.bezierCurveTo(-half * 1.02, half * 0.18, -half * 0.92, -half * 0.7, -half * 0.42, -half * 0.72);
      target.bezierCurveTo(-half * 0.12, -half * 0.74, 0, -half * 0.48, 0, -half * 0.32);
      target.bezierCurveTo(0, -half * 0.48, half * 0.12, -half * 0.74, half * 0.42, -half * 0.72);
      target.bezierCurveTo(half * 0.92, -half * 0.7, half * 1.02, half * 0.18, 0, half * 0.78);
      target.fill();
    } else if (action.sticker === "star") {
      target.beginPath();
      traceStickerStar(target, 5, half * 0.9, half * 0.4);
      target.fill();
    } else if (action.sticker === "flower") {
      for (let index = 0; index < 6; index += 1) {
        target.save();
        target.rotate(index * Math.PI / 3);
        target.beginPath();
        target.ellipse(0, -half * 0.48, half * 0.25, half * 0.43, 0, 0, Math.PI * 2);
        target.fill();
        target.restore();
      }
      target.beginPath();
      target.fillStyle = "rgba(255, 255, 255, 0.92)";
      target.arc(0, 0, half * 0.22, 0, Math.PI * 2);
      target.fill();
      target.stroke();
    } else if (action.sticker === "leaf") {
      target.beginPath();
      target.moveTo(-half * 0.68, half * 0.62);
      target.bezierCurveTo(-half * 0.86, -half * 0.28, -half * 0.08, -half * 0.88, half * 0.72, -half * 0.7);
      target.bezierCurveTo(half * 0.86, half * 0.08, half * 0.34, half * 0.74, -half * 0.68, half * 0.62);
      target.fill();
      target.beginPath();
      target.strokeStyle = "rgba(255, 255, 255, 0.9)";
      target.moveTo(-half * 0.56, half * 0.5);
      target.quadraticCurveTo(0, 0, half * 0.58, -half * 0.58);
      target.stroke();
    } else if (action.sticker === "cloud") {
      target.beginPath();
      target.moveTo(-half * 0.75, half * 0.38);
      target.bezierCurveTo(-half * 1.02, half * 0.18, -half * 0.88, -half * 0.22, -half * 0.55, -half * 0.25);
      target.bezierCurveTo(-half * 0.5, -half * 0.68, -half * 0.02, -half * 0.82, half * 0.22, -half * 0.48);
      target.bezierCurveTo(half * 0.58, -half * 0.64, half * 0.9, -half * 0.3, half * 0.78, 0);
      target.bezierCurveTo(half * 1.02, half * 0.12, half * 0.92, half * 0.44, half * 0.62, half * 0.46);
      target.lineTo(-half * 0.58, half * 0.46);
      target.bezierCurveTo(-half * 0.66, half * 0.46, -half * 0.72, half * 0.43, -half * 0.75, half * 0.38);
      target.fill();
    } else if (action.sticker === "sun") {
      for (let index = 0; index < 12; index += 1) {
        const angle = index * Math.PI / 6;
        target.beginPath();
        target.moveTo(Math.cos(angle) * half * 0.66, Math.sin(angle) * half * 0.66);
        target.lineTo(Math.cos(angle) * half * 0.92, Math.sin(angle) * half * 0.92);
        target.stroke();
      }
      target.beginPath();
      target.arc(0, 0, half * 0.5, 0, Math.PI * 2);
      target.fill();
    } else if (action.sticker === "sparkles") {
      target.beginPath();
      traceSparkle(target, -half * 0.2, -half * 0.12, half * 0.58);
      traceSparkle(target, half * 0.5, -half * 0.46, half * 0.25);
      traceSparkle(target, half * 0.52, half * 0.44, half * 0.2);
      target.fill();
    } else if (action.sticker === "smiley") {
      target.beginPath();
      target.arc(0, 0, half * 0.82, 0, Math.PI * 2);
      target.fill();
      target.fillStyle = "rgba(255, 255, 255, 0.94)";
      target.beginPath();
      target.arc(-half * 0.28, -half * 0.18, half * 0.09, 0, Math.PI * 2);
      target.arc(half * 0.28, -half * 0.18, half * 0.09, 0, Math.PI * 2);
      target.fill();
      target.strokeStyle = "rgba(255, 255, 255, 0.94)";
      target.lineWidth = Math.max(3, size * 0.045);
      target.beginPath();
      target.arc(0, half * 0.02, half * 0.4, Math.PI * 0.18, Math.PI * 0.82);
      target.stroke();
    }

    target.restore();
  };

  const applyAction = (target, action) => {
    if (action.type === "clear") {
      target.clearRect(0, 0, target.canvas.width, target.canvas.height);
      return;
    }

    if (
      action.type !== "stroke"
      && action.type !== "shape"
      && action.type !== "text"
      && action.type !== "sticker"
    ) {
      return;
    }

    if (action.type === "stroke" && action.points.length === 0) {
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

    if (action.type === "sticker") {
      drawSticker(target, action);
      target.restore();
      return;
    }

    if (action.type === "text") {
      target.font = `${action.fontStyle} ${action.fontSize}px ${action.fontFamily}`;
      target.textBaseline = "top";
      const lines = wrapCanvasText(target, action.text, action.maxWidth);
      const lineHeight = action.fontSize * 1.25;
      lines.forEach((line, index) => {
        target.fillText(line, action.x, action.y + (index * lineHeight));
      });
      target.restore();
      return;
    }

    if (action.type === "shape") {
      const start = action.start;
      const end = action.end;
      if (!start || !end) {
        target.restore();
        return;
      }

      target.beginPath();
      if (action.shape === "line") {
        target.moveTo(start.x, start.y);
        target.lineTo(end.x, end.y);
      } else if (action.shape === "rectangle") {
        target.rect(start.x, start.y, end.x - start.x, end.y - start.y);
      } else if (action.shape === "ellipse") {
        const radiusX = Math.abs(end.x - start.x) / 2;
        const radiusY = Math.abs(end.y - start.y) / 2;
        if (radiusX === 0 || radiusY === 0) {
          target.restore();
          return;
        }
        target.ellipse(
          (start.x + end.x) / 2,
          (start.y + end.y) / 2,
          radiusX,
          radiusY,
          0,
          0,
          Math.PI * 2
        );
      } else {
        target.restore();
        return;
      }
      target.stroke();
      target.restore();
      return;
    }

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
    editorInputControls.forEach((control) => {
      if (
        control instanceof HTMLButtonElement
        || control instanceof HTMLInputElement
        || control instanceof HTMLTextAreaElement
      ) {
        control.disabled = isSaving;
      }
    });

    penButton.setAttribute("aria-pressed", String(activeTool === "pen"));
    highlighterButton.setAttribute("aria-pressed", String(activeTool === "highlighter"));
    eraserButton.setAttribute("aria-pressed", String(activeTool === "eraser"));
    shapesButton.setAttribute("aria-pressed", String(activeTool === "shapes"));
    textButton.setAttribute("aria-pressed", String(activeTool === "text"));
    stickersButton.setAttribute("aria-pressed", String(activeTool === "stickers"));
    shapeSettings.hidden = activeTool !== "shapes";
    textSettings.hidden = activeTool !== "text";
    stickerSettings.hidden = activeTool !== "stickers";
    strokeSizeSettings.hidden = activeTool === "text" || activeTool === "stickers";
    canvas.classList.toggle("is-erasing", activeTool === "eraser");
    canvas.classList.toggle("is-highlighting", activeTool === "highlighter");
    canvas.classList.toggle("is-shaping", activeTool === "shapes");
    canvas.classList.toggle("is-placing-sticker", activeTool === "stickers");
    undoButton.disabled = isSaving || history.length === 0;
    redoButton.disabled = isSaving || redoHistory.length === 0;
    clearButton.disabled = isSaving || !hasDrawingContent;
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

    cancelInterruptedAction();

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

    const blob = await new Promise((resolve) => {
      exportCanvas.toBlob(resolve, "image/png");
    });
    if (!(blob instanceof Blob) || blob.size < 1) {
      showSaveError("Your browser could not prepare this drawing. Please try again.");
      return;
    }

    if (blob.size > MAX_SOURCE_EXPORT_BYTES) {
      showSaveError(
        "This browser export is unusually large to upload securely. Try simplifying the drawing slightly."
      );
      return;
    }

    try {
      backgroundInput.value = themeKey;
      const formData = new FormData(saveForm);
      formData.set("drawing_png", blob, "creative-journal.png");
      const response = await fetch(saveForm.action, {
        method: "POST",
        body: formData,
        credentials: "same-origin",
        headers: {
          Accept: "application/json",
        },
      });
      const responseData = await response.json().catch(() => null);
      if (
        !response.ok
        || responseData?.ok !== true
        || typeof responseData.redirect !== "string"
      ) {
        const message = typeof responseData?.message === "string"
          ? responseData.message
          : "Your creative journal could not be saved. Your drawing is still here, so you can try again.";
        showSaveError(message);
        return;
      }

      hasUnsavedChanges = false;
      window.location.assign(responseData.redirect);
    } catch (error) {
      showSaveError(
        "Your creative journal could not be saved. Your drawing is still here, so you can try again."
      );
    }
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

  const renderShapePreview = () => {
    clearStrokePreview();
    if (activeShape) {
      applyAction(previewContext, activeShape);
    }
  };

  const shapeIsLargeEnough = (shapeAction) => {
    const width = Math.abs(shapeAction.end.x - shapeAction.start.x);
    const height = Math.abs(shapeAction.end.y - shapeAction.start.y);

    if (shapeAction.shape === "line") {
      return Math.hypot(width, height) >= MIN_SHAPE_SIZE;
    }

    return width >= MIN_SHAPE_SIZE && height >= MIN_SHAPE_SIZE;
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
    if (isSaving) {
      return;
    }

    const action = history.pop();
    if (!action) {
      return;
    }

    redoHistory.push(action);
    hasUnsavedChanges = hasFlattenedHistory || history.length > 0;
    redraw();
  };

  const redo = () => {
    if (isSaving) {
      return;
    }

    const action = redoHistory.pop();
    if (!action) {
      return;
    }

    history.push(action);
    flattenOldestAction();
    hasUnsavedChanges = true;
    redraw();
  };

  const updateTextCount = () => {
    textCount.textContent = `${textInput.value.length} / ${TEXT_MAX_LENGTH}`;
  };

  const cancelTextPlacement = (returnFocus = true) => {
    pendingTextPlacement = null;
    textInput.value = "";
    textError.textContent = "";
    textEntry.hidden = true;
    textPlacementStatus.textContent = "Tap the canvas to choose where your caption begins.";
    updateTextCount();
    if (returnFocus) {
      textButton.focus();
    }
  };

  const beginTextPlacement = (point) => {
    pendingTextPlacement = point;
    textInput.value = "";
    textError.textContent = "";
    textEntry.hidden = false;
    textPlacementStatus.textContent = "Caption location selected. Enter your text below.";
    updateTextCount();
    window.requestAnimationFrame(() => {
      textInput.focus();
      textInput.scrollIntoView({ block: "nearest", behavior: "auto" });
    });
  };

  const createTextAction = (text, point) => {
    context.save();
    context.font = `${TEXT_FONT_STYLE} ${activeTextSize}px ${TEXT_FONT_FAMILY}`;

    let x = Math.max(
      TEXT_MARGIN,
      Math.min(point.x, canvas.width - TEXT_MARGIN - TEXT_MIN_WIDTH)
    );
    let maxWidth = Math.max(
      TEXT_MIN_WIDTH,
      Math.min(TEXT_MAX_WIDTH, canvas.width - x - TEXT_MARGIN)
    );
    let lines = wrapCanvasText(context, text, maxWidth);
    const lineHeight = activeTextSize * 1.25;
    let textHeight = lines.length * lineHeight;

    if (textHeight > canvas.height - (TEXT_MARGIN * 2)) {
      maxWidth = Math.min(TEXT_MAX_WIDTH, canvas.width - (TEXT_MARGIN * 2));
      x = Math.min(x, canvas.width - TEXT_MARGIN - maxWidth);
      lines = wrapCanvasText(context, text, maxWidth);
      textHeight = lines.length * lineHeight;
    }

    context.restore();
    const y = Math.max(
      TEXT_MARGIN,
      Math.min(point.y, canvas.height - TEXT_MARGIN - textHeight)
    );

    return {
      type: "text",
      x,
      y,
      text,
      color: colorInput.value,
      fontSize: activeTextSize,
      fontFamily: TEXT_FONT_FAMILY,
      fontStyle: TEXT_FONT_STYLE,
      maxWidth,
      opacity: 1,
      compositeOperation: "source-over",
    };
  };

  const confirmTextPlacement = () => {
    const text = textInput.value.trim().replace(/\s+/g, " ");
    if (!pendingTextPlacement) {
      return;
    }
    if (text === "") {
      textError.textContent = "Enter a caption before adding it.";
      textInput.focus();
      return;
    }

    commitAction(createTextAction(text, pendingTextPlacement));
    cancelTextPlacement();
  };

  const createStickerAction = (point) => {
    const radius = (activeStickerSize / 2) + STICKER_EDGE_PADDING;
    return {
      type: "sticker",
      sticker: activeStickerKind,
      x: Math.max(radius, Math.min(point.x, canvas.width - radius)),
      y: Math.max(radius, Math.min(point.y, canvas.height - radius)),
      size: activeStickerSize,
      color: colorInput.value,
    };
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

  const finishPointerAction = (event, cancelled = false) => {
    if (activePointerId === null || event.pointerId !== activePointerId) {
      return;
    }

    if (!cancelled && activeShape) {
      activeShape.end = pointFromEvent(event);
    }
    const completedStroke = activeStroke;
    const completedShape = activeShape;
    activePointerId = null;
    activeStroke = null;
    activeShape = null;
    clearStrokePreview();

    if (canvas.hasPointerCapture(event.pointerId)) {
      canvas.releasePointerCapture(event.pointerId);
    }

    if (!cancelled && completedStroke && completedStroke.points.length > 0) {
      commitAction(completedStroke);
    } else if (!cancelled && completedShape && shapeIsLargeEnough(completedShape)) {
      commitAction(completedShape);
    } else {
      redraw();
    }
  };

  const cancelInterruptedAction = () => {
    if (activePointerId === null) {
      return;
    }

    const pointerId = activePointerId;
    activePointerId = null;
    activeStroke = null;
    activeShape = null;
    clearStrokePreview();
    if (canvas.hasPointerCapture(pointerId)) {
      canvas.releasePointerCapture(pointerId);
    }
    redraw();
  };

  canvas.addEventListener("pointerdown", (event) => {
    if (isSaving || !event.isPrimary || activePointerId !== null) {
      return;
    }

    event.preventDefault();
    const point = pointFromEvent(event);
    if (activeTool === "text") {
      beginTextPlacement(point);
      return;
    }
    if (activeTool === "stickers") {
      commitAction(createStickerAction(point));
      return;
    }

    activePointerId = event.pointerId;
    canvas.setPointerCapture(event.pointerId);
    if (activeTool === "shapes") {
      activeShape = {
        type: "shape",
        shape: activeShapeKind,
        color: colorInput.value,
        size: Number(sizeInput.value),
        opacity: 1,
        compositeOperation: "source-over",
        start: point,
        end: point,
      };
      return;
    }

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
    if (event.pointerId !== activePointerId || (!activeStroke && !activeShape)) {
      return;
    }

    event.preventDefault();
    const events =
      typeof event.getCoalescedEvents === "function"
        ? event.getCoalescedEvents()
        : [event];
    if (activeShape) {
      const latestEvent = events[events.length - 1] || event;
      activeShape.end = pointFromEvent(latestEvent);
      renderShapePreview();
      return;
    }

    events.forEach(appendPoint);
    if (activeStroke.tool === "highlighter") {
      renderHighlighterPreview();
    }
  });

  canvas.addEventListener("pointerup", (event) => finishPointerAction(event));
  canvas.addEventListener("pointercancel", (event) => finishPointerAction(event, true));
  canvas.addEventListener("lostpointercapture", (event) => {
    if (event.pointerId === activePointerId) {
      finishPointerAction(event, true);
    }
  });
  window.addEventListener("blur", cancelInterruptedAction);
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      cancelInterruptedAction();
    }
  });

  const selectDrawingTool = (tool) => {
    if (activeTool === "text" && tool !== "text" && pendingTextPlacement) {
      cancelTextPlacement(false);
    }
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

  shapesButton.addEventListener("click", () => selectDrawingTool("shapes"));

  textButton.addEventListener("click", () => selectDrawingTool("text"));

  stickersButton.addEventListener("click", () => selectDrawingTool("stickers"));

  shapePresets.forEach((preset) => {
    preset.addEventListener("click", () => {
      if (!(preset instanceof HTMLButtonElement) || !preset.dataset.shape) {
        return;
      }

      activeShapeKind = preset.dataset.shape;
      shapePresets.forEach((shapePreset) => {
        shapePreset.setAttribute(
          "aria-pressed",
          String(shapePreset === preset)
        );
      });
    });
  });

  textSizePresets.forEach((preset) => {
    preset.addEventListener("click", () => {
      if (!(preset instanceof HTMLButtonElement) || !preset.dataset.textSize) {
        return;
      }

      activeTextSize = Number(preset.dataset.textSize);
      textSizePresets.forEach((sizePreset) => {
        sizePreset.setAttribute("aria-pressed", String(sizePreset === preset));
      });
    });
  });

  stickerPresets.forEach((preset) => {
    preset.addEventListener("click", () => {
      if (!(preset instanceof HTMLButtonElement) || !preset.dataset.sticker) {
        return;
      }
      if (!STICKER_KEYS.includes(preset.dataset.sticker)) {
        return;
      }

      activeStickerKind = preset.dataset.sticker;
      stickerPresets.forEach((stickerPreset) => {
        stickerPreset.setAttribute("aria-pressed", String(stickerPreset === preset));
      });
    });
  });

  stickerSizePresets.forEach((preset) => {
    preset.addEventListener("click", () => {
      if (!(preset instanceof HTMLButtonElement) || !preset.dataset.stickerSize) {
        return;
      }

      activeStickerSize = Number(preset.dataset.stickerSize);
      stickerSizePresets.forEach((sizePreset) => {
        sizePreset.setAttribute("aria-pressed", String(sizePreset === preset));
      });
    });
  });

  textInput.addEventListener("input", () => {
    textError.textContent = "";
    updateTextCount();
  });

  textConfirmButton.addEventListener("click", confirmTextPlacement);
  textCancelButton.addEventListener("click", () => cancelTextPlacement());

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
    if (!hasDrawingContent || clearCanvasDialog.open) {
      return;
    }

    clearDialogReturnFocus = clearButton;
    clearCanvasDialog.showModal();
    clearCanvasCancel.focus();
  });

  clearCanvasCancel.addEventListener("click", () => {
    clearCanvasDialog.close("cancelled");
  });

  clearCanvasConfirm.addEventListener("click", () => {
    if (hasDrawingContent) {
      commitAction({ type: "clear" });
      clearDialogReturnFocus = undoButton;
    }

    clearCanvasDialog.close("confirmed");
  });

  clearCanvasDialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    clearCanvasDialog.close("cancelled");
  });

  clearCanvasDialog.addEventListener("close", () => {
    const focusTarget = clearDialogReturnFocus;
    clearDialogReturnFocus = null;

    window.requestAnimationFrame(() => {
      if (focusTarget instanceof HTMLElement && !focusTarget.matches(":disabled")) {
        focusTarget.focus();
      }
    });
  });

  const requestInternalNavigation = (navigate, returnFocusTarget) => {
    if (!hasUnsavedChanges || confirmedInternalNavigation) {
      navigate();
      return;
    }

    pendingNavigation = navigate;
    navigationReturnFocus = returnFocusTarget;

    if (!unsavedDrawingDialog.open) {
      unsavedDrawingDialog.showModal();
    }
    unsavedDrawingCancel.focus();
  };

  unsavedDrawingCancel.addEventListener("click", () => {
    unsavedDrawingDialog.close("cancelled");
  });

  unsavedDrawingConfirm.addEventListener("click", () => {
    unsavedDrawingDialog.close("confirmed");
  });

  unsavedDrawingDialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    unsavedDrawingDialog.close("cancelled");
  });

  unsavedDrawingDialog.addEventListener("close", () => {
    const shouldNavigate = unsavedDrawingDialog.returnValue === "confirmed";
    const navigate = pendingNavigation;
    const focusTarget = navigationReturnFocus;
    pendingNavigation = null;
    navigationReturnFocus = null;

    if (shouldNavigate && typeof navigate === "function") {
      confirmedInternalNavigation = true;
      navigate();
      return;
    }

    window.requestAnimationFrame(() => {
      if (focusTarget instanceof HTMLElement && focusTarget.isConnected) {
        focusTarget.focus();
      }
    });
  });

  document.addEventListener("click", (event) => {
    if (
      event.defaultPrevented
      || event.button !== 0
      || event.ctrlKey
      || event.metaKey
      || event.shiftKey
      || event.altKey
      || !(event.target instanceof Element)
    ) {
      return;
    }

    const link = event.target.closest("a[href]");
    if (
      !(link instanceof HTMLAnchorElement)
      || link.hasAttribute("download")
      || (link.target && link.target.toLowerCase() !== "_self")
    ) {
      return;
    }

    const destination = new URL(link.href, window.location.href);
    if (
      destination.origin !== window.location.origin
      || (
        destination.pathname === window.location.pathname
        && destination.search === window.location.search
        && destination.hash !== window.location.hash
      )
    ) {
      return;
    }

    if (!hasUnsavedChanges || confirmedInternalNavigation) {
      return;
    }

    event.preventDefault();
    requestInternalNavigation(() => window.location.assign(destination.href), link);
  });

  if (logoutForm instanceof HTMLFormElement) {
    logoutForm.addEventListener("submit", (event) => {
      if (!hasUnsavedChanges || confirmedInternalNavigation) {
        return;
      }

      event.preventDefault();
      const returnFocusTarget = event.submitter instanceof HTMLElement
        ? event.submitter
        : logoutForm.querySelector('button[type="submit"]');
      requestInternalNavigation(
        () => HTMLFormElement.prototype.submit.call(logoutForm),
        returnFocusTarget
      );
    });
  }

  document.addEventListener("keydown", (event) => {
    if (clearCanvasDialog.open || unsavedDrawingDialog.open) {
      return;
    }

    const target = event.target;
    const isEditable = target instanceof HTMLElement && (
      target.isContentEditable
      || target instanceof HTMLInputElement
      || target instanceof HTMLTextAreaElement
      || target instanceof HTMLSelectElement
    );

    if (event.key === "Escape" && pendingTextPlacement) {
      event.preventDefault();
      cancelTextPlacement();
      return;
    }

    if (!isEditable && event.key === "Escape" && activePointerId !== null) {
      event.preventDefault();
      cancelInterruptedAction();
      return;
    }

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
    if (!hasUnsavedChanges || confirmedInternalNavigation) {
      return;
    }

    event.preventDefault();
    event.returnValue = "";
  });

  finishButton.addEventListener("click", submitComposedDrawing);

  updatePagePanelSelection();
  updateColorControls();
  updateSizeControls();
  updateTextCount();
  updateControls();
});
