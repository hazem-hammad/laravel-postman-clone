import { describe, it, expect, beforeEach } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { AuthEditor } from './auth-editor';
import { useTabsStore } from '@/stores/tabs-store';

function seedTab(patch: Record<string, unknown> = {}) {
  useTabsStore.setState({
    tabs: [
      {
        id: 't1',
        collectionId: null,
        requestId: null,
        name: 'New Request',
        method: 'GET',
        url: 'https://api.example.com/x',
        headers: [],
        params: [],
        bodyMode: null,
        body: null,
        auth: null,
        assertions: [],
        subTab: 'auth',
        lastResult: null,
        sending: false,
        dirty: false,
        ...patch,
      },
    ],
    activeId: 't1',
    recentlyClosedKeys: [],
  });
}

beforeEach(() => {
  seedTab();
});

describe('AuthEditor', () => {
  it('starts on the no-auth state when the tab has no auth', () => {
    render(<AuthEditor tabId="t1" />);
    const select = screen.getByLabelText('auth type') as HTMLSelectElement;
    expect(select.value).toBe('none');
  });

  it('switching to bearer seeds an empty bearer scheme on the tab', () => {
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('auth type'), { target: { value: 'bearer' } });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({ type: 'bearer', token: '' });
  });

  it('typing a bearer token writes through to the tab', () => {
    seedTab({ auth: { type: 'bearer', token: '' } });
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('bearer token'), { target: { value: 'sk-abc' } });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({ type: 'bearer', token: 'sk-abc' });
  });

  it('switching to basic seeds an empty basic scheme and edits flow through', () => {
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('auth type'), { target: { value: 'basic' } });
    fireEvent.change(screen.getByLabelText('basic username'), { target: { value: 'alice' } });
    fireEvent.change(screen.getByLabelText('basic password'), { target: { value: 'pw' } });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'basic',
      username: 'alice',
      password: 'pw',
    });
  });

  it('switching to api_key defaults to header location and edits flow through', () => {
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('auth type'), { target: { value: 'api_key' } });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'api_key',
      in: 'header',
      key: '',
      value: '',
    });

    fireEvent.change(screen.getByLabelText('api key name'), { target: { value: 'X-Api-Key' } });
    fireEvent.change(screen.getByLabelText('api key value'), { target: { value: 'k1' } });
    fireEvent.change(screen.getByLabelText('api key location'), { target: { value: 'query' } });

    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'api_key',
      in: 'query',
      key: 'X-Api-Key',
      value: 'k1',
    });
  });

  it('switching to oauth2_client_credentials seeds the four-field scheme and edits flow through', () => {
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('auth type'), {
      target: { value: 'oauth2_client_credentials' },
    });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'oauth2_client_credentials',
      token_url: '',
      client_id: '',
      client_secret: '',
      scope: null,
    });

    fireEvent.change(screen.getByLabelText('oauth2 token url'), {
      target: { value: 'https://auth.test/token' },
    });
    fireEvent.change(screen.getByLabelText('oauth2 client id'), { target: { value: 'cid' } });
    fireEvent.change(screen.getByLabelText('oauth2 client secret'), {
      target: { value: 'csec' },
    });
    fireEvent.change(screen.getByLabelText('oauth2 scope'), { target: { value: 'read' } });

    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'oauth2_client_credentials',
      token_url: 'https://auth.test/token',
      client_id: 'cid',
      client_secret: 'csec',
      scope: 'read',
    });
  });

  it('typing then clearing the scope field stores null rather than empty string', () => {
    seedTab({
      auth: {
        type: 'oauth2_client_credentials',
        token_url: 'https://auth.test/token',
        client_id: 'cid',
        client_secret: 'csec',
        scope: 'read',
      },
    });
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('oauth2 scope'), { target: { value: '' } });
    const auth = useTabsStore.getState().tabs[0].auth;
    expect(auth && 'scope' in auth ? auth.scope : 'unset').toBeNull();
  });

  it('changing scheme blanks out previously-typed fields (no carryover)', () => {
    seedTab({ auth: { type: 'bearer', token: 'sk-abc' } });
    render(<AuthEditor tabId="t1" />);
    fireEvent.change(screen.getByLabelText('auth type'), { target: { value: 'basic' } });
    expect(useTabsStore.getState().tabs[0].auth).toEqual({
      type: 'basic',
      username: '',
      password: '',
    });
  });
});
