/** Joins class names, dropping falsy entries. No conflict resolution: pass layout classes only. */
export function cn(
  ...classes: Array<string | false | null | undefined>
): string {
  return classes.filter(Boolean).join(" ");
}
