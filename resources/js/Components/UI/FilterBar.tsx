import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Search, X, Filter } from 'lucide-react';
import { Button } from './Button';

export interface FilterOption {
  key: string;
  label: string;
  options: { label: string; value: string | number }[];
}

interface FilterBarProps {
  searchPlaceholder?: string;
  filters?: FilterOption[];
  currentFilters?: Record<string, any>;
  baseUrl: string;
  actions?: React.ReactNode;
}

export const FilterBar: React.FC<FilterBarProps> = ({
  searchPlaceholder = 'Search records...',
  filters = [],
  currentFilters = {},
  baseUrl,
  actions,
}) => {
  const [search, setSearch] = useState<string>(currentFilters.search || '');
  const [selectedFilters, setSelectedFilters] = useState<Record<string, any>>(currentFilters);

  const applyFilters = (newFilters: Record<string, any>) => {
    const cleaned: Record<string, any> = {};
    Object.entries(newFilters).forEach(([k, v]) => {
      if (v !== '' && v !== null && v !== undefined) {
        cleaned[k] = v;
      }
    });
    router.get(baseUrl, cleaned, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });
  };

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const updated = { ...selectedFilters, search };
    setSelectedFilters(updated);
    applyFilters(updated);
  };

  const handleFilterChange = (key: string, value: string) => {
    const updated = { ...selectedFilters, [key]: value };
    setSelectedFilters(updated);
    applyFilters(updated);
  };

  const clearAll = () => {
    setSearch('');
    setSelectedFilters({});
    router.get(baseUrl, {}, { preserveState: true, preserveScroll: true, replace: true });
  };

  const hasActiveFilters = Object.values(selectedFilters).some((v) => v !== '' && v !== null && v !== undefined);

  return (
    <div className="bg-card border border-border rounded-xl p-4 mb-6 shadow-sm space-y-3">
      <div className="flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
        {/* Search */}
        <form onSubmit={handleSearchSubmit} className="flex-1 relative">
          <Search className="w-4 h-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={searchPlaceholder}
            className="w-full bg-background border border-input rounded-lg pl-9 pr-4 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition"
          />
          {search && (
            <button
              type="button"
              onClick={() => {
                setSearch('');
                const updated = { ...selectedFilters, search: '' };
                setSelectedFilters(updated);
                applyFilters(updated);
              }}
              className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
            >
              <X className="w-4 h-4" />
            </button>
          )}
        </form>

        {/* Dropdowns & Actions */}
        <div className="flex flex-wrap items-center gap-2">
          {filters.map((f) => (
            <select
              key={f.key}
              value={selectedFilters[f.key] || ''}
              onChange={(e) => handleFilterChange(f.key, e.target.value)}
              className="bg-background border border-input rounded-lg px-3 py-2 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition"
            >
              <option value="">{f.label}: All</option>
              {f.options.map((opt) => (
                <option key={String(opt.value)} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>
          ))}

          {hasActiveFilters && (
            <Button variant="ghost" size="sm" onClick={clearAll} className="text-muted-foreground hover:text-foreground">
              <X className="w-3.5 h-3.5 mr-1" /> Clear
            </Button>
          )}

          {actions}
        </div>
      </div>
    </div>
  );
};
