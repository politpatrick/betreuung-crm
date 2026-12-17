// App-Icon aus Resources/AppIcon.svg (das Symbol des CRM, quadratisch ohne Ecken – die Ecken setzt macOS) als
// iconset in allen Größen; bauen.sh macht daraus mit iconutil AppIcon.icns. Ohne Xcode, nur mit AppKit.
// Aufruf: swift icon-erzeugen.swift <svg> <Ziel.iconset>
// SPDX-License-Identifier: AGPL-3.0-or-later
import AppKit

let args = CommandLine.arguments
guard args.count == 3, let bild = NSImage(contentsOf: URL(fileURLWithPath: args[1])) else {
    FileHandle.standardError.write("Aufruf: swift icon-erzeugen.swift <svg> <Ziel.iconset>\n".data(using: .utf8)!)
    exit(1)
}
let ziel = URL(fileURLWithPath: args[2])
try? FileManager.default.createDirectory(at: ziel, withIntermediateDirectories: true)

for punkte in [16, 32, 128, 256, 512] {
    for faktor in [1, 2] {
        let px = punkte * faktor
        guard let rep = NSBitmapImageRep(bitmapDataPlanes: nil, pixelsWide: px, pixelsHigh: px, bitsPerSample: 8, samplesPerPixel: 4,
                                         hasAlpha: true, isPlanar: false, colorSpaceName: .deviceRGB, bytesPerRow: 0, bitsPerPixel: 0) else { exit(1) }
        NSGraphicsContext.saveGraphicsState()
        NSGraphicsContext.current = NSGraphicsContext(bitmapImageRep: rep)
        NSGraphicsContext.current?.imageInterpolation = .high
        bild.draw(in: NSRect(x: 0, y: 0, width: px, height: px))
        NSGraphicsContext.restoreGraphicsState()
        let name = "icon_\(punkte)x\(punkte)\(faktor == 2 ? "@2x" : "").png"
        try rep.representation(using: .png, properties: [:])!.write(to: ziel.appendingPathComponent(name))
    }
}
