import type { ReactNode } from "react";

type RecordColumn<Item> = {
  label: string;
  value: (item: Item) => ReactNode;
  numeric?: boolean;
  subtitle?: boolean;
};

export function ResponsivePurchaseTable<Item extends { id: number }>({
  caption, header, columns, items,
}: {
  caption: string;
  header: RecordColumn<Item>;
  columns: readonly RecordColumn<Item>[];
  items: readonly Item[];
}) {
  const subtitles = columns.filter(({ subtitle }) => subtitle);
  const details = columns.filter(({ subtitle }) => !subtitle);

  return (
    <>
      <div className="purchase-table-scroll" role="region" aria-label={caption} tabIndex={0}>
        <table className="responsive-purchase-table">
          <caption className="sr-only">{caption}</caption>
          <thead>
            <tr>
              <th scope="col">{header.label}</th>
              {columns.map(({ label, numeric }) => (
                <th key={label} scope="col" className={numeric ? "numeric" : undefined}>{label}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {items.map((item) => (
              <tr key={item.id}>
                <th scope="row">{header.value(item)}</th>
                {columns.map(({ label, numeric, value }) => (
                  <td key={label} className={numeric ? "numeric" : undefined}>{value(item)}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <ul className="purchase-records" role="list" aria-label={caption}>
        {items.map((item) => (
          <li className="purchase-record" key={item.id}>
            <div className="purchase-record-heading">
              <strong><span className="sr-only">{header.label}: </span>{header.value(item)}</strong>
              {subtitles.map(({ label, value }) => (
                <span className="purchase-record-subtitle" key={label}>
                  <span className="sr-only">{label}: </span>{value(item)}
                </span>
              ))}
            </div>
            <dl className="purchase-record-fields">
              {details.map(({ label, value }) => (
                <div key={label}>
                  <dt>{label}</dt>
                  <dd>{value(item)}</dd>
                </div>
              ))}
            </dl>
          </li>
        ))}
      </ul>
    </>
  );
}
