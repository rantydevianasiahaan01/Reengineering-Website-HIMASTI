import React, { useEffect, useRef, useState } from "react";
import { MEDIA_PRESETS } from "./SharedUI";

const ALLOWED_TYPES = ["image/jpeg", "image/jpg", "image/png", "image/webp"];
const ALLOWED_EXT_RE = /\.(jpe?g|png|webp)$/i;

async function compressImageIfNeeded(file, maxBytes, maxDim = 1920) {
    if (!file || typeof document === "undefined" || !ALLOWED_TYPES.includes(file.type)) {
        return file;
    }

    // Kompres hanya bila ukuran mendekati/melebihi 1.5 MB agar foto tajam tetap cepat diunggah
    const thresholdBytes = Math.min(maxBytes * 0.75, 1.5 * 1024 * 1024);
    if (file.size <= thresholdBytes) {
        return file;
    }

    return new Promise((resolve) => {
        const imgUrl = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            try {
                let { width, height } = img;
                if (width > maxDim || height > maxDim) {
                    const scale = Math.min(maxDim / width, maxDim / height);
                    width = Math.round(width * scale);
                    height = Math.round(height * scale);
                }

                const canvas = document.createElement("canvas");
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext("2d");
                if (!ctx) {
                    URL.revokeObjectURL(imgUrl);
                    resolve(file);
                    return;
                }
                ctx.drawImage(img, 0, 0, width, height);

                const outType = file.type === "image/png" ? "image/webp" : file.type;
                const outExt = outType === "image/webp" ? "webp" : "jpg";

                canvas.toBlob(
                    (blob) => {
                        URL.revokeObjectURL(imgUrl);
                        if (!blob || blob.size >= file.size) {
                            resolve(file);
                            return;
                        }
                        const baseName = file.name.replace(/\.[^.]+$/, "");
                        resolve(new File([blob], `${baseName}.${outExt}`, { type: outType }));
                    },
                    outType,
                    0.85
                );
            } catch {
                URL.revokeObjectURL(imgUrl);
                resolve(file);
            }
        };
        img.onerror = () => {
            URL.revokeObjectURL(imgUrl);
            resolve(file);
        };
        img.src = imgUrl;
    });
}

export default function ImageUploadField({
    id,
    label,
    preset = "card",
    ratio,
    fit,
    focalPoint,
    currentUrl = null,
    value = null,
    multiple = false,
    required = false,
    maxSizeMb = 2,
    compress = true,
    helperText,
    onChange,
}) {
    const presetCfg = MEDIA_PRESETS[preset] || MEDIA_PRESETS.card;
    const previewRatio = ratio || presetCfg.aspectRatio;
    const previewFit = fit || presetCfg.fit;
    const previewPos = focalPoint || presetCfg.focalPoint;

    const inputRef = useRef(null);
    const [errorMsg, setErrorMsg] = useState("");
    const [processing, setProcessing] = useState(false);
    const [previewUrls, setPreviewUrls] = useState([]);

    useEffect(() => {
        const files = multiple
            ? Array.isArray(value)
                ? value.filter((f) => f instanceof File)
                : []
            : value instanceof File
            ? [value]
            : [];

        const urls = files.map((f) => URL.createObjectURL(f));
        setPreviewUrls(urls);

        return () => {
            urls.forEach((u) => URL.revokeObjectURL(u));
        };
    }, [value, multiple]);

    const handleFileChange = async (e) => {
        const picked = Array.from(e.target.files || []);
        setErrorMsg("");

        if (picked.length === 0) {
            onChange(multiple ? [] : null);
            return;
        }

        const maxBytes = maxSizeMb * 1024 * 1024;
        setProcessing(true);
        const processed = [];

        for (const rawFile of picked) {
            if (!ALLOWED_EXT_RE.test(rawFile.name) && !ALLOWED_TYPES.includes(rawFile.type)) {
                setErrorMsg(`Format "${rawFile.name}" tidak didukung. Gunakan JPG, PNG, atau WEBP.`);
                setProcessing(false);
                if (inputRef.current) inputRef.current.value = "";
                onChange(multiple ? [] : null);
                return;
            }

            const finalFile = compress ? await compressImageIfNeeded(rawFile, maxBytes) : rawFile;
            if (finalFile.size > maxBytes) {
                setErrorMsg(`Ukuran "${finalFile.name}" melebihi batas maksimal ${maxSizeMb} MB.`);
                setProcessing(false);
                if (inputRef.current) inputRef.current.value = "";
                onChange(multiple ? [] : null);
                return;
            }
            processed.push(finalFile);
        }

        setProcessing(false);
        onChange(multiple ? processed : processed[0] || null);
    };

    const resetChoice = () => {
        setErrorMsg("");
        if (inputRef.current) inputRef.current.value = "";
        onChange(multiple ? [] : null);
    };

    const singlePreview = !multiple ? previewUrls[0] || currentUrl : null;
    const hasNewSelection = multiple ? previewUrls.length > 0 : Boolean(previewUrls[0]);

    return (
        <div className="img-upload-field">
            {label && <label htmlFor={id}>{label}</label>}

            <div className="img-upload-box">
                {!multiple && (
                    <div
                        className="img-upload-preview"
                        style={{
                            aspectRatio: previewRatio,
                            padding: previewFit === "contain" ? "6px" : 0,
                        }}
                    >
                        {singlePreview ? (
                            <img
                                src={singlePreview}
                                alt={label || "Pratinjau gambar"}
                                style={{
                                    objectFit: previewFit,
                                    objectPosition: previewPos,
                                    borderRadius: previewFit === "contain" ? "8px" : 0,
                                }}
                            />
                        ) : (
                            <span className="img-upload-placeholder">
                                Pratinjau ({previewRatio.replace(/\s+/g, "")})
                            </span>
                        )}
                    </div>
                )}

                <div className="img-upload-controls">
                    <input
                        ref={inputRef}
                        id={id}
                        type="file"
                        multiple={multiple}
                        required={required && !currentUrl}
                        accept=".jpg,.jpeg,.png,.webp"
                        onChange={handleFileChange}
                    />
                    <div className="img-upload-meta">
                        {processing
                            ? "Mengoptimalkan ukuran gambar..."
                            : helperText || `Format JPG, PNG, atau WEBP · Maks. ${maxSizeMb} MB · Rasio target ${previewRatio}`}
                    </div>
                    {hasNewSelection && (
                        <button
                            type="button"
                            className="btn btn-outline btn-sm"
                            style={{ alignSelf: "flex-start", padding: "4px 10px", fontSize: "12px" }}
                            onClick={resetChoice}
                        >
                            Batalkan pilihan baru
                        </button>
                    )}
                    {errorMsg && <div className="img-upload-err" role="alert">{errorMsg}</div>}
                </div>

                {multiple && previewUrls.length > 0 && (
                    <div className="img-upload-multi-grid">
                        {previewUrls.map((u, idx) => (
                            <div key={u} className="img-upload-multi-item">
                                <img
                                    src={u}
                                    alt={`Pratinjau ${idx + 1}`}
                                    style={{ objectFit: previewFit, objectPosition: previewPos }}
                                />
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
