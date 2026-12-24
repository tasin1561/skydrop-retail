import { imgWidths, sizedImg } from "@/lib/img";

/** A category photo. Amazon's product shots on white are shown whole on a grey tile; photos on people fill the frame. */
export function Photo({ src, sizes, className = "", eager = false }: { src: string; sizes: string; className?: string; eager?: boolean }) {
  const whole = /media-amazon\.com|images-amazon\.com/.test(src);
  return (
    <span className={"ph " + className} data-fit={whole ? "contain" : "cover"}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={sizedImg(src, 360)} srcSet={imgWidths(src, [160, 240, 360, 480, 720])} sizes={sizes} alt="" loading={eager ? "eager" : "lazy"} fetchPriority={eager ? "high" : undefined} decoding="async" />
    </span>
  );
}
