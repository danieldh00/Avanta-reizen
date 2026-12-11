import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import CrmOverviewView from '../CrmOverviewView.vue';

const session = vi.hoisted((): { user: unknown } => ({ user: null }));
vi.mock('@/session', () => ({ useSession: () => ({ user: session.user }) }));

describe('CrmOverviewView', () => {
  it('greets the user', () => {
    session.user = ref({ name: 'Kim' });
    expect(mount(CrmOverviewView).text()).toContain('Welkom, Kim.');
  });

  it('shows only the title without a user', () => {
    session.user = ref(null);
    const text = mount(CrmOverviewView).text();
    expect(text).toContain('Overzicht');
    expect(text).not.toContain('Welkom');
  });
});
