/**
 * The component library (ADR 0009). Views import from '@/components' only; that also loads the design tokens and the
 * font once. Screens are built from these parts plus an API client, never from bare tables, inputs or dialogs.
 */
import { defineAsyncComponent } from 'vue';
import './styles/tokens.css';

export { default as ActionBar } from './ActionBar.vue';
export { default as AppButton } from './AppButton.vue';
export { default as AppIcon } from './AppIcon.vue';
export { default as AppShell } from './AppShell.vue';
export { default as BlockEditor } from './BlockEditor.vue';
export { default as BlockFieldInput } from './BlockFieldInput.vue';
export { default as CheckboxInput } from './CheckboxInput.vue';
export { default as ConfirmDialog } from './ConfirmDialog.vue';
export { default as DataList } from './DataList.vue';
export { default as DateInput } from './DateInput.vue';
export { default as EmailInput } from './EmailInput.vue';
export { default as EmptyState } from './EmptyState.vue';
export { default as ErrorState } from './ErrorState.vue';
export { default as ExportButton } from './ExportButton.vue';
export { default as FileInput } from './FileInput.vue';
export { default as FilterBar } from './FilterBar.vue';
export { default as FilterChips } from './FilterChips.vue';
export { default as FormField } from './FormField.vue';
export { default as ListPagination } from './ListPagination.vue';
export { default as LoadingState } from './LoadingState.vue';
export { default as ModalDialog } from './ModalDialog.vue';
export { default as MoneyInput } from './MoneyInput.vue';
export { default as MultiSelect } from './MultiSelect.vue';
export { default as NoticeMessage } from './NoticeMessage.vue';
export { default as PageContainer } from './PageContainer.vue';
export { default as PageHeader } from './PageHeader.vue';
export { default as PanelTabs } from './PanelTabs.vue';
export { default as PhotoField } from './PhotoField.vue';
export { default as PhotoGrid } from './PhotoGrid.vue';
export { default as PhotoListField } from './PhotoListField.vue';
export { default as PhotoPicker } from './PhotoPicker.vue';
export { default as RadioGroup } from './RadioGroup.vue';
export { default as SearchField } from './SearchField.vue';
export { default as SelectInput } from './SelectInput.vue';
export { default as SensitiveBlock } from './SensitiveBlock.vue';
export { default as SettingsForm } from './SettingsForm.vue';
export { default as SidePanel } from './SidePanel.vue';
export { default as SplitView } from './SplitView.vue';
export { default as StatusBadge } from './StatusBadge.vue';
export { default as SubNav } from './SubNav.vue';
export { default as TextArea } from './TextArea.vue';
export { default as TextInput } from './TextInput.vue';
export { default as ToastHost } from './ToastHost.vue';

/** The text editor brings TipTap (about 100 kB); it loads only on the screens that show it. */
export const RichTextEditor = defineAsyncComponent(() => import('./RichTextEditor.vue'));
export type {
  BadgeTone,
  DataColumn,
  DataSort,
  FilterChip,
  PanelTab,
  PhotoLoader,
  PhotoPage,
  PhotoTile,
  RichTextPhotos,
  SelectOption,
  SubNavGroup,
} from './types';
export type { Block, BlockCatalog, BlockChoice, BlockFieldDef, BlockStyleDef, BlockTypeDef } from './blocks';
export { blockSummary, newBlock, newBlockId } from './blocks';
export type { Crumb, NavGroup, NavItem, ShellUser } from './navigation';
export type { IconName } from './icons';
export { showToast, dismissToast } from './toast';
export { INCOMPLETE_DATE, formatAmount, formatDate, formatDateTime, formatEuro, parseEuroToCents } from './format';
