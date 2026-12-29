# Medora visual assets

## Typography

The public site and the administration panel share two variable typefaces. Vite bundles them locally from the versions in [package-lock.json](../package-lock.json). The page does not need to contact a third-party font host.

| Typeface | Use | Package | License and attribution |
| --- | --- | --- | --- |
| Figtree | Latin text, numbers and the Medora wordmark | [@fontsource-variable/figtree](https://fontsource.org/fonts/figtree) | [SIL OFL 1.1 · Figtree Project Authors](../public/licenses/figtree.txt) |
| Alexandria | Arabic text | [@fontsource-variable/alexandria](https://fontsource.org/fonts/alexandria) | [SIL OFL 1.1 · Alexandria Project Authors](../public/licenses/alexandria.txt) |

The license files are copied from the corresponding packages. When upgrading either font, check the package's LICENSE and refresh the copy under `public/licenses/`. The Docker build includes both notices.

## Images

The 15 WebP assets in [public/care](../public/care) come from OpenAI image generation for this project. The people and clinic scenes are fictional. The illustrations identify specialties and are decorative. The source PNG files are kept outside the repository. [The image manifest](care-assets.json) lists SHA-256 checksums for each source PNG and its shipped WebP.

| File group | Art direction | Origin |
| --- | --- | --- |
| `care.webp` | Pediatrician and child, soft blue and lilac | Generated for this update |
| `story0.webp` through `story3.webp` | Eye consultation, mobile booking, report discussion and follow-up | Generated for this update |
| `cardiologist`, `dermatologist`, `ophthalmologist`, `orthopedic`, `pediatrician` | Glass heart, skin, eye, knee and teddy bear | Generated for this update |
| `anesthesiologist`, `gynecologist`, `neurologist`, `oncologist`, `psychiatrist` | Glass mask, uterus, brain, ribbon and profile | Existing exports matched visually and by pixel comparison to earlier generated PNGs from this project |

The main photo is 1254 × 1254 pixels, the four supporting scenes are 619 × 619, and the ten specialty icons are 360 × 360. Keep faces clear of both the Arabic and English text overlays when replacing a scene. Update the corresponding manifest entry and recapture any affected [README screenshots](images/) using synthetic local accounts.

This inventory covers the current care images and web fonts. It does not grant rights to earlier revisions, user uploads or third-party packages.
