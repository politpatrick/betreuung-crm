// swift-tools-version: 6.0
// Mac-App „Betreuung“: bündelt die Weboberflächen (CRM, paperless) in einem Fenster mit Seitenleiste und baut nichts
// nach (ADR 0022). Bauen ohne Xcode: app-swiftui/bauen.sh
// SPDX-License-Identifier: AGPL-3.0-or-later
import PackageDescription

let package = Package(
    name: "Betreuung",
    platforms: [.macOS(.v14)],
    targets: [
        .executableTarget(name: "Betreuung", path: "Sources/Betreuung")
    ]
)
