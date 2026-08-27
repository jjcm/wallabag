#!/usr/bin/env python3
"""Regenerate the self-hosted Material Icons subset font.

Scans templates/, assets/ and src/ for tokens that are valid Material Icons
names (per the codepoints map shipped with material-design-icons-iconfont),
adds a safety list of icons Materialize injects at runtime, and subsets the
full TTF down to assets/fonts/MaterialIcons-Subset.woff2.

Requires: pip install fonttools brotli
Run from the repository root after adding or removing icons.
"""

import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
PACKAGE = ROOT / "node_modules/material-design-icons-iconfont/dist/fonts"
OUT_FONT = ROOT / "assets/fonts/MaterialIcons-Subset.woff2"
OUT_LIST = ROOT / "assets/fonts/material-icons-subset.txt"

# Icons injected by JavaScript (Materialize widgets, dynamic state toggles)
# that a static scan of class="material-icons" contents would miss.
SAFETY = {
    "arrow_drop_down", "arrow_drop_up", "close", "check", "chevron_left",
    "chevron_right", "clear", "error_outline", "navigate_before",
    "navigate_next", "first_page", "last_page", "unarchive", "star_border",
    "expand_more", "expand_less", "keyboard_arrow_up", "keyboard_arrow_down",
}


def main():
    codepoints = json.loads((PACKAGE / "MaterialIcons-Regular.json").read_text())
    valid = set(codepoints)

    tokens = set()
    for base in ("templates", "assets", "src"):
        for path in (ROOT / base).rglob("*"):
            if path.suffix in (".twig", ".js", ".php", ".scss") and "fonts" not in path.parts:
                try:
                    text = path.read_text()
                except (UnicodeDecodeError, OSError):
                    continue
                tokens |= set(re.findall(r"[a-z][a-z0-9_]{2,29}", text))

    used = sorted((tokens & valid) | SAFETY)
    OUT_LIST.write_text("\n".join(used) + "\n")

    unicodes = ",".join(format(int(str(codepoints[name]), 16), "X") for name in used)
    subprocess.run(
        [
            "pyftsubset",
            str(PACKAGE / "MaterialIcons-Regular.ttf"),
            f"--unicodes={unicodes}",
            "--text=" + " ".join(used),
            # The icon ligatures live in the rlig feature; --no-layout-closure
            # stops the subsetter from pulling every ligature whose letter
            # components survive back into the font.
            "--layout-features=rlig,liga,ccmp",
            "--no-layout-closure",
            "--flavor=woff2",
            f"--output-file={OUT_FONT}",
        ],
        check=True,
    )
    size = OUT_FONT.stat().st_size
    print(f"{len(used)} icons -> {OUT_FONT} ({size} bytes)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
