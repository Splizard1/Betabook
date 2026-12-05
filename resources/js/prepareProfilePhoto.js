export async function prepareProfilePhoto(file, maxBytes) {
    if (file.size <= maxBytes) return file;

    const image = await createImageBitmap(file, {
        imageOrientation: "from-image",
    });

    try {
        const canvas = document.createElement("canvas");
        const context = canvas.getContext("2d");
        if (!context) throw new Error("Could not resize the profile photo.");

        // Keep quality fixed and reduce dimensions if the file is still too large.
        for (const maxEdge of [1600, 1200, 900, 640]) {
            const scale = Math.min(
                1,
                maxEdge / Math.max(image.width, image.height),
            );
            canvas.width = Math.max(1, Math.round(image.width * scale));
            canvas.height = Math.max(1, Math.round(image.height * scale));
            context.imageSmoothingQuality = "high";
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            const resized = await new Promise((resolve) =>
                canvas.toBlob(resolve, "image/webp", 0.9),
            );
            if (resized?.size && resized.size <= maxBytes) {
                // Browsers without a WebP encoder return a PNG.
                const extension =
                    resized.type === "image/webp" ? "webp" : "png";
                return new File([resized], `profile-photo.${extension}`, {
                    type: resized.type,
                });
            }
        }

        throw new Error(
            "Could not resize the profile photo to fit the upload limit.",
        );
    } finally {
        image.close();
    }
}
