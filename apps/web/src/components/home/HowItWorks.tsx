import { getT } from "@/i18n/server";
import type { MsgKey } from "@/i18n/core";

const STEPS: { title: MsgKey; text: MsgKey }[] = [
  { title: "how.s1.title", text: "how.s1.text" },
  { title: "how.s2.title", text: "how.s2.text" },
  { title: "how.s3.title", text: "how.s3.text" },
  { title: "how.s4.title", text: "how.s4.text" },
];

export async function HowItWorks({ compact }: { compact?: boolean }) {
  const { t, digits } = await getT();
  return (
    <section className={compact ? "" : "mt-10"} aria-labelledby="how">
      {!compact && (
        <div className="mb-4 px-4 sm:px-0">
          <h2 id="how" className="text-lg font-extrabold tracking-tight sm:text-xl">
            {t("how.title")}
          </h2>
          <p className="text-sm text-ink-2">{t("how.sub")}</p>
        </div>
      )}
      <ol className="grid px-4 sm:grid-cols-2 sm:gap-x-6 sm:px-0 lg:grid-cols-4">
        {STEPS.map((s, i) => (
          <li key={s.title} className="flex gap-3 border-t border-line py-4">
            <span className="w-5 shrink-0 text-xl leading-6 tabular-nums text-ink-3">{digits(i + 1)}</span>
            <div>
              <h3 className="text-sm font-semibold">{t(s.title)}</h3>
              <p className="mt-0.5 text-xs leading-relaxed text-ink-2">{t(s.text)}</p>
            </div>
          </li>
        ))}
      </ol>
    </section>
  );
}
