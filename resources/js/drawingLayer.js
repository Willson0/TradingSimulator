import { fmt } from "./api";

export const ratios = [0, 0.236, 0.382, 0.5, 0.618, 0.786, 1];

export class DrawingLayer {
  constructor(chart) {
    this.chart = chart;
    this.shapes = [];
    this.views = [{ zOrder: () => "top", renderer: () => this }];
  }
  attached({ requestUpdate }) {
    this.invalidate = requestUpdate;
  }
  detached() {
    this.invalidate = null;
  }
  paneViews() {
    return this.views;
  }
  set(shapes) {
    this.shapes = shapes;
    this.invalidate?.();
  }
  draw(target) {
    if (!this.shapes.length) return;
    target.useMediaCoordinateSpace(({ context: ctx, mediaSize }) => {
      ctx.save();
      ctx.strokeStyle = "#8164fa";
      ctx.lineWidth = 2;
      ctx.lineJoin = ctx.lineCap = "round";
      ctx.fillStyle = this.chart.ink;
      for (const shape of this.shapes) {
        const points = shape.points.map(([t, v]) => [
          this.chart.x(t),
          this.chart.main.priceToCoordinate(v),
        ]);
        if (points.some((p) => !p.every(Number.isFinite))) continue;
        const [[x, y], [endX, endY] = [x, y]] = points;
        if (shape.text) {
          ctx.font = "21px sans-serif";
          ctx.fillText(shape.text, x, y);
          continue;
        }
        if (shape.tool === 2 || shape.tool === 4) {
          if (shape.tool === 4) {
            ctx.save();
            ctx.fillStyle = "#8164fa22";
            ctx.fillRect(x, y, endX - x, endY - y);
            ctx.strokeRect(x, y, endX - x, endY - y);
            ctx.restore();
          }
          ctx.font = "12px sans-serif";
          for (const level of shape.tool === 2 ? ratios : [0, 0.5, 1]) {
            const py = y + (endY - y) * level;
            ctx.beginPath();
            ctx.moveTo(x, py);
            ctx.lineTo(endX, py);
            ctx.stroke();
            const price =
              shape.points[0][1] +
              level * (shape.points[1][1] - shape.points[0][1]);
            const label = (shape.tool === 2 ? level + " · " : "") + fmt(price);
            ctx.fillText(
              label,
              Math.min(
                Math.min(x, endX) + 3,
                mediaSize.width - ctx.measureText(label).width,
              ),
              py - 4,
            );
          }
        } else {
          ctx.beginPath();
          ctx.moveTo(x, y);
          for (let j = 1; j < points.length; j++) ctx.lineTo(...points[j]);
          ctx.stroke();
        }
        if (shape.tool !== 6) {
          ctx.save();
          ctx.fillStyle = ctx.strokeStyle;
          for (const p of points) {
            ctx.beginPath();
            ctx.arc(...p, 3.5, 0, Math.PI * 2);
            ctx.fill();
          }
          ctx.restore();
        }
      }
      ctx.restore();
    });
  }
}
