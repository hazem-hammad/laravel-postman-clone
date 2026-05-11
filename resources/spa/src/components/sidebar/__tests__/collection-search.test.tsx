import { describe, expect, it, beforeEach } from 'vitest';
import { fireEvent, render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { CollectionSearch } from '../collection-search';
import { CollectionTree } from '../collection-tree';
import { useCollectionsStore } from '@/stores/collections-store';

beforeEach(() => {
  useCollectionsStore.setState({
    entries: [
      { id: 'col-1', name: 'My API', source: 'config', missing: false },
    ],
    loaded: {
      'col-1': {
        id: 'col-1',
        name: 'My API',
        description: null,
        variables: {},
        items: [
          {
            type: 'request',
            id: 'r-login',
            name: 'Login user',
            method: 'POST',
            url: 'https://api.example.com/login',
            headers: [],
            params: [],
            body_mode: null,
            body: null,
            auth: null,
          },
          {
            type: 'request',
            id: 'r-logout',
            name: 'Logout',
            method: 'POST',
            url: 'https://api.example.com/logout',
            headers: [],
            params: [],
            body_mode: null,
            body: null,
            auth: null,
          },
          {
            type: 'request',
            id: 'r-products',
            name: 'List products',
            method: 'GET',
            url: 'https://api.example.com/products',
            headers: [],
            params: [],
            body_mode: null,
            body: null,
            auth: null,
          },
        ],
      },
    },
    loadingIds: new Set(),
    error: null,
  });
});

describe('CollectionSearch', () => {
  it('renders the search input with the correct aria-label and placeholder', () => {
    const { getByLabelText } = render(
      <CollectionSearch value="" onChange={() => {}} />,
    );
    const input = getByLabelText('Search collection') as HTMLInputElement;
    expect(input).toBeTruthy();
    expect(input.placeholder).toBe('Search requests…');
  });

  it('typing fires onChange with the new value', () => {
    let captured = '';
    const { getByLabelText } = render(
      <CollectionSearch value="" onChange={(v) => (captured = v)} />,
    );
    fireEvent.change(getByLabelText('Search collection'), {
      target: { value: 'login' },
    });
    expect(captured).toBe('login');
  });
});

describe('CollectionTree fuzzy search integration', () => {
  it('shows the recursive tree (no flat list) when the query is empty', () => {
    const { queryByRole } = render(
      <MemoryRouter>
        <CollectionTree />
      </MemoryRouter>,
    );
    // No flat results listbox should be rendered without a query.
    expect(queryByRole('listbox', { name: 'Search results' })).toBeNull();
  });

  it('typing into the search switches to a flat list of matching requests', () => {
    const { getByLabelText, getByRole, queryByText } = render(
      <MemoryRouter>
        <CollectionTree />
      </MemoryRouter>,
    );
    fireEvent.change(getByLabelText('Search collection'), {
      target: { value: 'login' },
    });
    const listbox = getByRole('listbox', { name: 'Search results' });
    expect(listbox).toBeTruthy();
    // The "Login user" request should be in the result list. Its name is
    // rendered split across text nodes by `HighlightMatch`, so we assert
    // against the listbox's combined textContent instead of `getByText`.
    expect(listbox.textContent).toContain('Login user');
    // "List products" should not match the query.
    expect(queryByText('List products')).toBeNull();
  });
});
