import { formatOperationalDateTime } from '../../../shared/formatters/dateTime';
import type { EventCalendarMode } from './eventCalendarTypes';

export function calendarRange(anchor: Date, mode: EventCalendarMode): { queryStart: Date; queryEnd: Date } {
  if (mode === 'day') {
    return { queryStart: startOfDay(anchor), queryEnd: endOfDay(anchor) };
  }

  if (mode === 'week') {
    const days = weekRange(anchor);
    return { queryStart: startOfDay(days[0]), queryEnd: endOfDay(days[6]) };
  }

  const days = monthGrid(anchor);
  return { queryStart: startOfDay(days[0]), queryEnd: endOfDay(days[days.length - 1]) };
}

export function monthGrid(anchor: Date): Date[] {
  const first = new Date(anchor.getFullYear(), anchor.getMonth(), 1);
  const start = addDays(first, -first.getDay());

  return Array.from({ length: 42 }, (_, index) => addDays(start, index));
}

export function weekRange(anchor: Date): Date[] {
  const start = addDays(startOfDay(anchor), -anchor.getDay());
  return Array.from({ length: 7 }, (_, index) => addDays(start, index));
}

export function moveAnchor(anchor: Date, mode: EventCalendarMode, amount: number): Date {
  if (mode === 'day') return addDays(anchor, amount);
  if (mode === 'week') return addDays(anchor, amount * 7);
  return addMonths(anchor, amount);
}

export function inputDateToLocalDate(value: string): Date {
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return new Date();
  return new Date(year, month - 1, day);
}

export function toInputDate(date: Date): string {
  return [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
  ].join('-');
}

export function toDateTimeInput(date: Date): string {
  return `${toInputDate(date)}T${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}

export function addDays(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days, date.getHours(), date.getMinutes(), date.getSeconds());
}

export function addMonths(date: Date, months: number): Date {
  return new Date(date.getFullYear(), date.getMonth() + months, Math.min(date.getDate(), 28));
}

export function startOfDay(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate(), 0, 0, 0);
}

export function endOfDay(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate(), 23, 59, 59);
}

export function isSameDate(a: Date, b: Date): boolean {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}

export function isSameMonth(a: Date, b: Date): boolean {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth();
}

export function isSameWeek(a: Date, b: Date): boolean {
  const week = weekRange(b);
  return a >= week[0] && a <= endOfDay(week[6]);
}

export function monthTitle(date: Date): string {
  return new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' }).format(date);
}

export function fullDateTitle(date: Date): string {
  return new Intl.DateTimeFormat('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }).format(date);
}

export function rangeTitle(anchor: Date, mode: EventCalendarMode): string {
  if (mode === 'day') {
    return fullDateTitle(anchor);
  }

  if (mode === 'week') {
    const days = weekRange(anchor);
    return `${formatOperationalDateTime(days[0], { variant: 'full' }).split(',')[0]} - ${formatOperationalDateTime(days[6], { variant: 'full' }).split(',')[0]}`;
  }

  return monthTitle(anchor);
}

export function timeLabel(date: Date): string {
  return new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit' }).format(date);
}
