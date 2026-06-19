export function TruncatedText({ value, className = '' }: { value: unknown; className?: string }) {
  const text = value === null || value === undefined || value === '' ? '-' : String(value);
  return (
    <span className={`block truncate ${className}`} title={text}>
      {text}
    </span>
  );
}
