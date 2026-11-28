"use client";

import { Area, AreaChart, Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { formatNumber, shortDate } from "@/lib/format";

/*
 * Chart palette (validated with the dataviz palette validator, light surface #fff):
 *   primary series  #2f53a0 (navy-500)   secondary series  #b27a19 (gold-600)
 * Single-series charts use the primary only. Grid and axes are recessive slate.
 */
export const SERIES = { primary: "#2f53a0", secondary: "#b27a19" };
const AXIS = { stroke: "#94a3b8", fontSize: 11, tickLine: false, axisLine: false };
const GRID = <CartesianGrid stroke="#e2e8f0" strokeDasharray="3 3" vertical={false} />;

function TooltipBox({ active, payload, label, labelFormatter }) {
  if (!active || !payload?.length) return null;
  return (
    <div className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg">
      <p className="mb-1 font-semibold text-navy-900">{labelFormatter ? labelFormatter(label) : label}</p>
      {payload.map((p) => (
        <p key={p.dataKey} className="flex items-center gap-2 text-slate-700">
          <span className="h-2 w-2 rounded-full" style={{ background: p.color }} aria-hidden="true" />
          {p.name}: <strong className="tabular-nums text-navy-950">{formatNumber(p.value)}</strong>
        </p>
      ))}
    </div>
  );
}

export function VotesByDateChart({ data, showInvalid = true, height = 260 }) {
  return (
    <ResponsiveContainer width="100%" height={height}>
      <AreaChart data={data} margin={{ top: 10, right: 12, left: -12, bottom: 0 }}>
        <defs>
          <linearGradient id="fillValid" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stopColor={SERIES.primary} stopOpacity={0.25} />
            <stop offset="1" stopColor={SERIES.primary} stopOpacity={0} />
          </linearGradient>
        </defs>
        {GRID}
        <XAxis dataKey="date" tickFormatter={shortDate} {...AXIS} minTickGap={16} />
        <YAxis allowDecimals={false} {...AXIS} />
        <Tooltip content={<TooltipBox labelFormatter={shortDate} />} cursor={{ stroke: "#94a3b8", strokeDasharray: "3 3" }} />
        {showInvalid && <Legend iconType="circle" wrapperStyle={{ fontSize: 12, color: "#475569" }} />}
        <Area type="monotone" dataKey="votes" name="Valid votes" stroke={SERIES.primary} strokeWidth={2} fill="url(#fillValid)" activeDot={{ r: 5, strokeWidth: 2, stroke: "#fff" }} />
        {showInvalid && <Area type="monotone" dataKey="invalidated" name="Invalidated" stroke={SERIES.secondary} strokeWidth={2} fill="none" strokeDasharray="5 3" activeDot={{ r: 5, strokeWidth: 2, stroke: "#fff" }} />}
      </AreaChart>
    </ResponsiveContainer>
  );
}

export function VotesByHourChart({ data, height = 260 }) {
  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={data} margin={{ top: 10, right: 8, left: -12, bottom: 0 }} barCategoryGap={2}>
        {GRID}
        <XAxis dataKey="hour" {...AXIS} interval={2} tickFormatter={(h) => h.slice(0, 2)} />
        <YAxis allowDecimals={false} {...AXIS} />
        <Tooltip content={<TooltipBox />} cursor={{ fill: "#eef3fb" }} />
        <Bar dataKey="votes" name="Votes" fill={SERIES.primary} radius={[4, 4, 0, 0]} />
      </BarChart>
    </ResponsiveContainer>
  );
}

/** Horizontal bars — category / participant on the y axis (single measure). */
export function HorizontalBarChart({ data, labelKey, valueKey = "votes", valueName = "Votes", height }) {
  const h = height ?? Math.max(160, data.length * 34 + 30);
  return (
    <ResponsiveContainer width="100%" height={h}>
      <BarChart data={data} layout="vertical" margin={{ top: 4, right: 24, left: 8, bottom: 0 }} barCategoryGap={6}>
        <CartesianGrid stroke="#e2e8f0" strokeDasharray="3 3" horizontal={false} />
        <XAxis type="number" allowDecimals={false} {...AXIS} />
        <YAxis type="category" dataKey={labelKey} width={140} {...AXIS} tick={{ fill: "#334155", fontSize: 11 }} />
        <Tooltip content={<TooltipBox />} cursor={{ fill: "#eef3fb" }} />
        <Bar dataKey={valueKey} name={valueName} fill={SERIES.primary} radius={[0, 4, 4, 0]} isAnimationActive={false} label={{ position: "right", fill: "#334155", fontSize: 11, formatter: (v) => formatNumber(v) }} />
      </BarChart>
    </ResponsiveContainer>
  );
}
