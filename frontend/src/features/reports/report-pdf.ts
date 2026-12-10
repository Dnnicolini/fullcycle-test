import type { TDocumentDefinitions, TableCell } from "pdfmake/interfaces";
import { formatCount } from "@/features/purchases/format";
import { reportTypes, type ReportData, type ReportDates, type ReportType } from "./report-data";

const fonts = {
  Roboto: {
    normal: "Roboto-Regular.ttf",
    bold: "Roboto-Medium.ttf",
    italics: "Roboto-Italic.ttf",
    bolditalics: "Roboto-MediumItalic.ttf",
  },
};
const sideMargin = 36;
const dateFormatter = new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeZone: "UTC" });

function formatReportDay(iso: string) {
  return dateFormatter.format(new Date(`${iso}T00:00:00Z`));
}

function reportDocument(type: ReportType, dates: ReportDates, data: ReportData): TDocumentDefinitions {
  const title = reportTypes[type].title;
  const range = `${formatReportDay(dates.dateFrom)} a ${formatReportDay(dates.dateTo)}`;
  const head: TableCell[] = data.columns.map((column) => ({
    text: column.label,
    style: "columnHeader",
    alignment: column.numeric ? "right" : "left",
  }));
  const rows: TableCell[][] = data.rows.map((row) => row.map((text, index) => ({
    text,
    alignment: data.columns[index].numeric ? "right" : "left",
  })));

  return {
    pageSize: "A4",
    pageMargins: [sideMargin, 106, sideMargin, 44],
    info: { title, author: "Arctron" },
    defaultStyle: { font: "Roboto", fontSize: 9, color: "#0F172A", lineHeight: 1.15 },
    styles: {
      brand: { fontSize: 10, bold: true, color: "#2B36E6" },
      title: { fontSize: 22, bold: true, margin: [0, 4, 0, 3] },
      note: { fontSize: 9, color: "#475569" },
      columnHeader: { color: "#0F172A", fillColor: "#EEF2FF", bold: true },
    },
    header: {
      margin: [sideMargin, 26, sideMargin, 0],
      stack: [
        { text: "ARCTRON", style: "brand" },
        { text: title, style: "title" },
        { text: `Período: ${range}   |   ${formatCount(data.rows.length)} ${data.rows.length === 1 ? "registro" : "registros"}`, style: "note" },
      ],
    },
    footer: (page, totalPages) => ({
      text: `Página ${page} de ${totalPages}`,
      alignment: "right",
      margin: [sideMargin, 12, sideMargin, 0],
      style: "note",
    }),
    content: [{
      table: { headerRows: 1, dontBreakRows: true, widths: data.columns.map(({ width }) => width), body: [head, ...rows] },
      layout: {
        hLineWidth: () => 0.5,
        hLineColor: () => "#E2E8F0",
        vLineWidth: () => 0,
        paddingTop: () => 6,
        paddingBottom: () => 6,
        paddingLeft: () => 7,
        paddingRight: () => 7,
      },
    }],
  };
}

export async function downloadReport(type: ReportType, dates: ReportDates, data: ReportData, signal: AbortSignal) {
  const [pdfMake, resources] = await Promise.all([import("pdfmake/build/pdfmake"), import("pdfmake/build/vfs_fonts")]);
  signal.throwIfAborted();
  const pdf = pdfMake.createPdf(reportDocument(type, dates, data), {}, fonts, resources.default);
  const blob = await new Promise<Blob>((resolve, reject) => {
    const stream = pdf.getStream();
    const chunks: ArrayBuffer[] = [];
    stream.on("data", (chunk: Uint8Array) => chunks.push(new Uint8Array(chunk).buffer));
    stream.on("error", reject);
    stream.on("end", () => resolve(new Blob(chunks, { type: "application/pdf" })));
    stream.end();
  });
  signal.throwIfAborted();

  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `arctron-${reportTypes[type].slug}-${dates.dateFrom}-a-${dates.dateTo}.pdf`;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
