import { ImageResponse } from "next/og";

// The picture shown when a page without its own (home, stores, categories, deals) is shared on Facebook or WhatsApp.
export const alt = "Skydrop Retail: shop Amazon, Flipkart, Myntra and Nykaa from Bangladesh";
export const size = { width: 1200, height: 630 };
export const contentType = "image/png";

export default function Image() {
  return new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", flexDirection: "column", justifyContent: "space-between", padding: 72, background: "#0b2e2c", color: "#ffffff" }}>
        <div style={{ display: "flex", fontSize: 40, fontWeight: 700 }}>
          Skydrop<span style={{ color: "#ff8f6b", marginLeft: 10 }}>Retail</span>
        </div>
        <div style={{ display: "flex", flexDirection: "column", gap: 24 }}>
          <div style={{ display: "flex", fontSize: 76, fontWeight: 700, lineHeight: 1.08, letterSpacing: -2 }}>Shop Amazon, Flipkart, Myntra and Nykaa from Bangladesh</div>
          <div style={{ display: "flex", fontSize: 32, color: "#c9dedb" }}>Prices in taka, import duty included</div>
        </div>
        <div style={{ display: "flex", justifyContent: "space-between", fontSize: 28, color: "#c9dedb" }}>
          <div style={{ display: "flex" }}>We buy in India. Skydrop delivers to your door.</div>
          <div style={{ display: "flex", color: "#ffffff" }}>retail.skydrop.global</div>
        </div>
      </div>
    ),
    size,
  );
}
