#!/usr/bin/env python3
"""Build the installable JT Sitemap ZIP from the tracked extension sources."""

from io import BytesIO
from pathlib import Path
from xml.etree import ElementTree
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]


def write_entry(archive, name, data):
    entry = ZipInfo(name)
    entry.external_attr = 0o100644 << 16
    archive.writestr(entry, data, compress_type=ZIP_DEFLATED, compresslevel=9)


def write_directory(archive, directory):
    for path in sorted(directory.rglob("*")):
        relative = path.relative_to(directory)
        if path.is_file() and not any(part.startswith(".") for part in relative.parts):
            write_entry(archive, relative.as_posix(), path.read_bytes())


def main():
    package = ROOT / "pkg_jtsitemap"
    manifest = ElementTree.parse(package / "pkg_jtsitemap.xml")
    version = manifest.findtext("version")
    files = manifest.find("files")
    output = ROOT / "releases" / f"pkg_jtsitemap_{version}.zip"
    output.parent.mkdir(exist_ok=True)

    with ZipFile(output, "w") as archive:
        write_directory(archive, package)

        for extension in files:
            filename = extension.text.strip()
            source = ROOT / Path(filename).stem
            child_version = ElementTree.parse(source / "jtsitemap.xml").findtext("version")
            if child_version != version:
                raise ValueError(f"{source.name} version {child_version} does not match {version}")

            buffer = BytesIO()
            with ZipFile(buffer, "w") as child:
                write_directory(child, source)
            write_entry(archive, f"{files.get('folder')}/{filename}", buffer.getvalue())

    print(output)


if __name__ == "__main__":
    main()
