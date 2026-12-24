import { imgWidths, sizedImg } from "@/lib/img";

/** A category photo. Clothes on people fill the frame (`fill`); product shots are shown whole on a grey tile. */
export function Photo({ src, sizes, className = "", eager = false, fill = false, middle = false }: { src: string; sizes: string; className?: string; eager?: boolean; fill?: boolean; middle?: boolean }) {
  const amazon = /media-amazon\.com|images-amazon\.com/.test(src);
  const cover = fill && !amazon;
  return (
    <span className={"ph " + className} data-fit={cover ? "cover" : "contain"} data-pad={amazon || undefined} data-middle={middle || undefined}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={sizedImg(src, 360)} srcSet={imgWidths(src, [160, 240, 360, 480, 720])} sizes={sizes} alt="" loading={eager ? "eager" : "lazy"} fetchPriority={eager ? "high" : undefined} decoding="async" />
    </span>
  );
}

/** Fashion photos fill the frame: clothes from the top (faces and necklines), shoes, bags and watches from the middle. */
export const frame = (path: string) => ({ fill: path.startsWith("fashion"), middle: !path.includes("clothing") });
