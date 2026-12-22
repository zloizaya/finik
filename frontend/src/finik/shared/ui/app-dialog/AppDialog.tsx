'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Xmark } from '@gravity-ui/icons';
import { Button, Icon, PortalProvider } from '@gravity-ui/uikit';
import clsx from 'clsx';
import {
  Children,
  Fragment,
  createContext,
  isValidElement,
  useContext,
  useEffect,
  useId,
  useRef,
} from 'react';
import type {
  ComponentProps,
  CSSProperties,
  ElementType,
  ReactNode,
  RefObject,
} from 'react';
import styles from './AppDialog.module.css';

export type AppDialogSize = 's' | 'm' | 'l' | 'sm' | 'md' | 'lg' | 'fullscreen' | number | string;
export type AppDialogMaxWidth = 's' | 'm' | 'l' | 'sm' | 'md' | 'lg' | number | string;
export type AppDialogVariant = 'modal' | 'offcanvas';
export type AppDrawerPlacement = 'left' | 'right' | 'top' | 'bottom';

interface DialogContextValue {
  titleId: string;
}

const DialogContext = createContext<DialogContextValue>({ titleId: '' });

interface DialogRootProps {
  open: boolean;
  onRequestClose: (reason?: string) => void;
  titleId: string;
  labelledBy?: string;
  label?: string;
  describedBy?: string;
  qa?: string;
  size?: AppDialogSize;
  maxWidth?: AppDialogMaxWidth;
  fullWidth?: boolean;
  variant?: AppDialogVariant;
  placement?: AppDrawerPlacement;
  width?: number | string;
  contentOverflow?: 'visible' | 'auto';
  disableEscapeKeyDown?: boolean;
  disableOutsideClick?: boolean;
  initialFocus?: RefObject<HTMLElement | null> | 'cancel' | 'apply';
  returnFocus?: boolean | RefObject<HTMLElement | null>;
  onEscapeKeyDown?: (event: Event) => void;
  className?: string;
  surfaceClassName?: string;
  contentClassName?: string;
  hasCloseButton?: boolean;
  closeLabel?: string;
  id?: string;
  children: ReactNode;
}

let bodyScrollLocks = 0;
let previousBodyOverflow = '';
const dialogStack: symbol[] = [];

function lockBodyScroll(): void {
  if (typeof document === 'undefined') return;
  if (bodyScrollLocks === 0) {
    previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
  }
  bodyScrollLocks += 1;
}

function unlockBodyScroll(): void {
  if (typeof document === 'undefined') return;
  bodyScrollLocks = Math.max(0, bodyScrollLocks - 1);
  if (bodyScrollLocks === 0) {
    document.body.style.overflow = previousBodyOverflow;
  }
}

function dialogSizeValue(size: AppDialogSize | undefined): string | undefined {
  if (typeof size === 'string' && !['s', 'm', 'l', 'sm', 'md', 'lg', 'fullscreen'].includes(size)) {
    return size;
  }
  switch (size) {
    case 's':
    case 'sm':
      return '480px';
    case 'l':
    case 'lg':
      return '900px';
    case 'fullscreen':
      return '100vw';
    case 'm':
    case 'md':
      return '720px';
    case undefined:
      return undefined;
    default:
      return typeof size === 'number' ? `${size}px` : undefined;
  }
}

function maxWidthValue(maxWidth: AppDialogMaxWidth | undefined): string | undefined {
  if (typeof maxWidth === 'string' && !['s', 'm', 'l', 'sm', 'md', 'lg'].includes(maxWidth)) {
    return maxWidth;
  }
  switch (maxWidth) {
    case 's':
    case 'sm':
      return '480px';
    case 'l':
    case 'lg':
      return '900px';
    case 'm':
    case 'md':
      return '720px';
    case undefined:
      return undefined;
    default:
      return typeof maxWidth === 'number' ? `${maxWidth}px` : undefined;
  }
}

function findInitialFocus(
  dialog: HTMLDialogElement,
  initialFocus: DialogRootProps['initialFocus'],
): HTMLElement | null {
  if (initialFocus && typeof initialFocus === 'object') {
    return initialFocus.current;
  }
  if (initialFocus === 'cancel' || initialFocus === 'apply') {
    const action = dialog.querySelector<HTMLElement>(`[data-dialog-action="${initialFocus}"]`);
    return action?.querySelector<HTMLElement>('button') ?? action;
  }
  return dialog.querySelector<HTMLElement>('[autofocus], [data-autofocus]');
}

function resolveReturnTarget(
  returnFocus: DialogRootProps['returnFocus'],
  previous: HTMLElement | null,
): HTMLElement | null {
  if (returnFocus === false) return null;
  if (returnFocus && typeof returnFocus === 'object') {
    return returnFocus.current;
  }
  return previous;
}

function hasOpenInnerPopup(dialog: HTMLDialogElement): boolean {
  return (
    dialog.querySelector(
      '[aria-haspopup="listbox"][aria-expanded="true"], [aria-haspopup="menu"][aria-expanded="true"], [aria-haspopup="tree"][aria-expanded="true"]',
    ) !== null
  );
}

function DialogRoot({
  open,
  onRequestClose,
  titleId,
  labelledBy,
  label,
  describedBy,
  qa,
  size = 'm',
  maxWidth,
  width,
  fullWidth = false,
  variant = 'modal',
  placement = 'right',
  contentOverflow = 'visible',
  disableEscapeKeyDown = false,
  disableOutsideClick = false,
  initialFocus,
  returnFocus,
  onEscapeKeyDown,
  className,
  surfaceClassName,
  contentClassName,
  hasCloseButton = true,
  closeLabel = 'Закрыть',
  id,
  children,
}: DialogRootProps) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const previousFocusRef = useRef<HTMLElement | null>(null);
  const suppressNativeCloseRef = useRef(false);
  const latestPropsRef = useRef({
    disableEscapeKeyDown,
    disableOutsideClick,
    onEscapeKeyDown,
    onRequestClose,
  });

  useEffect(() => {
    latestPropsRef.current = {
      disableEscapeKeyDown,
      disableOutsideClick,
      onEscapeKeyDown,
      onRequestClose,
    };
  });

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!open || !dialog) return;

    const stackToken = Symbol('app-dialog');
    dialogStack.push(stackToken);

    previousFocusRef.current =
      document.activeElement instanceof HTMLElement ? document.activeElement : null;

    if (!dialog.open) {
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
    }

    lockBodyScroll();

    const handleGlobalKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      if (dialogStack[dialogStack.length - 1] !== stackToken) return;
      const current = latestPropsRef.current;
      if (current.disableEscapeKeyDown) return;
      if (hasOpenInnerPopup(dialog)) {
        // Первый Escape закрывает список/меню внутри диалога (Select, Menu и т.п.),
        // а не сам диалог. preventDefault не даёт нативному <dialog> получить cancel.
        event.preventDefault();
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      current.onEscapeKeyDown?.(event);
      current.onRequestClose('escape');
    };
    window.addEventListener('keydown', handleGlobalKeyDown, true);

    const focusTimer = window.setTimeout(() => {
      if (!dialog.isConnected || !dialog.open) return;
      const target = findInitialFocus(dialog, initialFocus);
      if (target && !dialog.contains(document.activeElement)) {
        target.focus();
      }
    }, 0);

    return () => {
      window.removeEventListener('keydown', handleGlobalKeyDown, true);
      const stackIndex = dialogStack.lastIndexOf(stackToken);
      if (stackIndex !== -1) dialogStack.splice(stackIndex, 1);
      window.clearTimeout(focusTimer);
      unlockBodyScroll();
      if (dialog.open) {
        suppressNativeCloseRef.current = true;
        if (typeof dialog.close === 'function') {
          dialog.close();
        } else {
          dialog.removeAttribute('open');
        }
        suppressNativeCloseRef.current = false;
      }
      const returnTarget = resolveReturnTarget(returnFocus, previousFocusRef.current);
      if (returnTarget && returnTarget.isConnected) {
        returnTarget.focus();
      }
    };
    // The dialog must call showModal()/close() only when visibility changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const handleCancel = (event: React.SyntheticEvent<HTMLDialogElement>) => {
    event.preventDefault();
    const dialog = event.currentTarget;
    if (hasOpenInnerPopup(dialog)) return;
    const current = latestPropsRef.current;
    if (current.disableEscapeKeyDown) return;
    current.onEscapeKeyDown?.(event.nativeEvent);
    current.onRequestClose('escape');
  };

  const handleClick = (event: React.MouseEvent<HTMLDialogElement>) => {
    if (event.target !== event.currentTarget) return;
    if (disableOutsideClick) return;
    onRequestClose('outsideClick');
  };

  const handleTabKeyDown = (event: React.KeyboardEvent<HTMLDialogElement>) => {
    if (event.key !== 'Tab') return;
    const dialog = dialogRef.current;
    if (!dialog) return;
    const focusable = Array.from(
      dialog.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ).filter((element) => !element.hasAttribute('hidden') && element.getAttribute('aria-hidden') !== 'true');
    if (focusable.length === 0) {
      event.preventDefault();
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement;
    if (event.shiftKey) {
      if (active === first || !dialog.contains(active)) {
        event.preventDefault();
        last.focus();
      }
    } else if (active === last) {
      event.preventDefault();
      first.focus();
    } else if (!dialog.contains(active)) {
      event.preventDefault();
      first.focus();
    }
  };

  const handleNativeClose = () => {
    if (!open || suppressNativeCloseRef.current) return;
    onRequestClose('close');
  };

  const style = {
    '--app-dialog-width': dialogSizeValue(width ?? size),
    '--app-dialog-max-width': maxWidthValue(maxWidth),
  } as CSSProperties;

  // Как и Gravity Dialog (keepMounted=false), закрытое окно не остаётся в DOM:
  // иначе скрытые формы/тексты находились бы в queryByText и жили бы с устаревшим state.
  if (!open) return null;

  return (
    <DialogContext.Provider value={{ titleId }}>
      <dialog
        ref={dialogRef}
        id={id}
        role="dialog"
        aria-modal="true"
        aria-labelledby={labelledBy}
        aria-label={labelledBy ? undefined : label}
        aria-describedby={describedBy}
        className={clsx(styles.dialog, 'g-dialog', 'app-dialog', className)}
        data-variant={variant}
        data-placement={placement}
        data-size={typeof size === 'number' ? 'custom' : size}
        data-overflow={contentOverflow}
        data-full-width={fullWidth ? 'true' : undefined}
        data-qa={qa}
        style={style}
        onCancel={handleCancel}
        onKeyDown={handleTabKeyDown}
        onClick={handleClick}
        onClose={handleNativeClose}
      >
        <PortalProvider container={dialogRef as unknown as RefObject<HTMLElement | null>}>
          <div className={clsx(styles.surface, surfaceClassName)}>
            {hasCloseButton ? (
              <Button
                type="button"
                view="flat"
                size="l"
                className={styles.closeButton}
                aria-label={closeLabel}
                onClick={() => onRequestClose('closeButtonClick')}
              >
                <Icon data={Xmark} size={20} aria-hidden />
              </Button>
            ) : null}
            <div className={clsx(styles.content, contentClassName)}>{children}</div>
          </div>
        </PortalProvider>
      </dialog>
    </DialogContext.Provider>
  );
}

function DialogHeader({
  caption = '',
  subtitle,
  id,
  as = 'div',
  insertBefore,
  insertAfter,
  alignItems,
  gap,
  className,
}: {
  caption?: ReactNode;
  subtitle?: ReactNode;
  id?: string;
  as?: ElementType;
  insertBefore?: ReactNode;
  insertAfter?: ReactNode;
  alignItems?: string;
  gap?: string;
  className?: string;
}) {
  const { titleId } = useContext(DialogContext);
  const resolvedId = id ?? titleId;
  const Caption = as;
  const headerStyle: CSSProperties | undefined =
    alignItems || gap ? { alignItems, gap } : undefined;

  return (
    <div
      className={clsx(styles.header, 'g-dialog-header', className)}
      style={headerStyle}
    >
      {insertBefore}
      {subtitle ? (
        <div className={styles.headerText}>
          <Caption id={resolvedId} className={clsx(styles.title, 'g-dialog__caption')}>
            {caption}
          </Caption>
          <div className={styles.headerSubtitle}>{subtitle}</div>
        </div>
      ) : (
        <Caption id={resolvedId} className={clsx(styles.title, 'g-dialog__caption')}>
          {caption}
        </Caption>
      )}
      {insertAfter}
    </div>
  );
}

function DialogBody({
  children,
  className,
  hasBorders = false,
}: {
  children?: ReactNode;
  className?: string;
  hasBorders?: boolean;
}) {
  return (
    <div
      className={clsx(
        styles.body,
        'g-dialog__body',
        hasBorders && styles.bodyBorders,
        className,
      )}
    >
      {children}
    </div>
  );
}

function DialogDivider({ className }: { className?: string }) {
  return <hr className={clsx(styles.divider, 'g-dialog-divider', className)} />;
}

interface DialogFooterProps {
  onClickButtonCancel?: () => void;
  onClickButtonApply?: () => void;
  loading?: boolean;
  textButtonCancel?: ReactNode;
  textButtonApply?: ReactNode;
  propsButtonCancel?: Record<string, unknown>;
  propsButtonApply?: Record<string, unknown>;
  preset?: 'default' | 'success' | 'danger';
  children?: ReactNode;
  errorText?: ReactNode;
  showError?: boolean;
  renderButtons?: (buttonApply: ReactNode, buttonCancel: ReactNode) => ReactNode;
  className?: string;
}

function DialogFooter({
  onClickButtonCancel,
  onClickButtonApply,
  loading = false,
  textButtonCancel,
  textButtonApply,
  propsButtonCancel,
  propsButtonApply,
  children,
  errorText,
  showError = false,
  renderButtons,
  className,
}: DialogFooterProps) {
  const cancelProps = {
    type: 'button',
    view: textButtonApply ? 'flat' : 'normal',
    size: 'l',
    width: 'max',
    onClick: onClickButtonCancel,
    disabled: loading,
    ...propsButtonCancel,
  } as unknown as ComponentProps<typeof Button>;

  const applyProps = {
    type: 'submit',
    view: 'action',
    size: 'l',
    width: 'max',
    onClick: onClickButtonApply,
    loading,
    ...propsButtonApply,
  } as unknown as ComponentProps<typeof Button>;

  const buttonCancel = (
    <div className={clsx(styles.footerButton, 'g-dialog-footer__button')} data-dialog-action="cancel">
      <Button {...cancelProps}>{textButtonCancel}</Button>
    </div>
  );

  const buttonApply = (
    <div className={clsx(styles.footerButton, 'g-dialog-footer__button')} data-dialog-action="apply">
      <Button {...applyProps}>{textButtonApply}</Button>
      {errorText && showError ? <div className={styles.footerError}>{errorText}</div> : null}
    </div>
  );

  let buttons: ReactNode = null;
  if (renderButtons) {
    buttons = renderButtons(buttonApply, buttonCancel);
  } else if (textButtonCancel || textButtonApply) {
    buttons = (
      <>
        {textButtonCancel ? buttonCancel : null}
        {textButtonApply ? buttonApply : null}
      </>
    );
  }

  if (!buttons && !children) return null;

  return (
    <div className={clsx(styles.footer, 'g-dialog-footer', className)}>
      {children ? <div className={styles.footerChildren}>{children}</div> : null}
      {buttons ? <div className={styles.footerButtons}>{buttons}</div> : null}
    </div>
  );
}

function findHeaderId(children: ReactNode): string | undefined {
  let result: string | undefined;

  Children.forEach(children, (child) => {
    if (result !== undefined || !isValidElement(child)) return;
    if (child.type === DialogHeader) {
      const props = child.props as { id?: string };
      if (props.id) result = props.id;
      return;
    }
    if (child.type === Fragment) {
      result = findHeaderId((child.props as { children?: ReactNode }).children);
      return;
    }
    const nested = (child.props as { children?: ReactNode }).children;
    if (nested) result = findHeaderId(nested);
  });

  return result;
}

export interface DialogProps extends Omit<DialogRootProps, 'open' | 'onRequestClose' | 'titleId' | 'width' | 'variant' | 'placement' | 'surfaceClassName' | 'contentClassName' | 'children'> {
  open?: boolean;
  onClose?: (event?: unknown, reason?: string) => void;
  onOpenChange?: (open: boolean, event?: unknown, reason?: string) => void;
  onEscapeKeyDown?: (event: Event) => void;
  children?: ReactNode;
  'aria-label'?: string;
  'aria-labelledby'?: string;
  'aria-describedby'?: string;
  ariaLabel?: string;
  ariaLabelledby?: string;
}

function DialogComponent({
  open = false,
  onClose,
  onOpenChange,
  children,
  'aria-label': ariaLabelProp,
  'aria-labelledby': ariaLabelledByProp,
  'aria-describedby': ariaDescribedByProp,
  ariaLabelledby,
  labelledBy,
  ariaLabel,
  label,
  ...rest
}: DialogProps) {
  const generatedId = useId();
  const headerId = findHeaderId(children) ?? generatedId;
  const explicitLabelledBy = labelledBy ?? ariaLabelledby ?? ariaLabelledByProp;
  const resolvedLabel = label ?? ariaLabel ?? ariaLabelProp;
  const requestClose = (reason?: string) => {
    onOpenChange?.(false, undefined, reason);
    onClose?.(undefined, reason);
  };

  return (
    <DialogRoot
      {...rest}
      open={Boolean(open)}
      onRequestClose={requestClose}
      titleId={headerId}
      labelledBy={explicitLabelledBy ?? (resolvedLabel ? undefined : headerId)}
      label={resolvedLabel}
      describedBy={ariaDescribedByProp}
    >
      {children}
    </DialogRoot>
  );
}

DialogComponent.displayName = 'Dialog';

export const Dialog = Object.assign(DialogComponent, {
  Header: DialogHeader,
  Body: DialogBody,
  Footer: DialogFooter,
  Divider: DialogDivider,
});

export interface AppDialogProps {
  open: boolean;
  onClose: () => void;
  title?: ReactNode;
  /** Контекст под заголовком: период, выбранный объект и т. п. */
  subtitle?: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  size?: AppDialogSize;
  variant?: AppDialogVariant;
  placement?: AppDrawerPlacement;
  maxWidth?: AppDialogMaxWidth;
  width?: number | string;
  fullWidth?: boolean;
  contentOverflow?: 'visible' | 'auto';
  disableEscapeKeyDown?: boolean;
  disableOutsideClick?: boolean;
  preventClose?: boolean;
  initialFocus?: RefObject<HTMLElement | null> | 'cancel' | 'apply';
  returnFocus?: boolean | RefObject<HTMLElement | null>;
  onEscapeKeyDown?: (event: Event) => void;
  qa?: string;
  className?: string;
  footerClassName?: string;
  hasCloseButton?: boolean;
  closeLabel?: string;
  id?: string;
  titleId?: string;
  ariaLabel?: string;
  ariaLabelledBy?: string;
  ariaDescribedBy?: string;
  'aria-label'?: string;
  'aria-labelledby'?: string;
  'aria-describedby'?: string;
}

/**
 * Единое диалоговое окно Finik на нативном <dialog>.
 *
 * `variant="modal"` — центрированное модальное окно, `variant="offcanvas"` —
 * боковая панель. В браузере используется showModal(), поэтому фокус-трап,
 * Esc и top-layer обеспечиваются нативным элементом <dialog>.
 */
export function AppDialog({
  open,
  onClose,
  title,
  subtitle,
  children,
  footer,
  size = 'm',
  variant = 'modal',
  placement = 'right',
  maxWidth,
  width,
  fullWidth = false,
  contentOverflow = 'visible',
  disableEscapeKeyDown = false,
  disableOutsideClick = false,
  preventClose = false,
  initialFocus,
  returnFocus,
  onEscapeKeyDown,
  qa,
  className,
  footerClassName,
  hasCloseButton = true,
  closeLabel,
  id,
  titleId: titleIdProp,
  ariaLabel,
  ariaLabelledBy,
  ariaDescribedBy,
  'aria-label': ariaLabelProp,
  'aria-labelledby': ariaLabelledByProp,
  'aria-describedby': ariaDescribedByProp,
}: AppDialogProps) {
  const generatedId = useId();
  const titleId = titleIdProp ?? `app-dialog-title-${generatedId}`;
  const resolvedLabel = ariaLabel ?? ariaLabelProp;
  const resolvedLabelledBy = ariaLabelledBy ?? ariaLabelledByProp;
  const resolvedDescribedBy = ariaDescribedBy ?? ariaDescribedByProp;

  return (
    <DialogRoot
      open={open}
      onRequestClose={onClose}
      titleId={titleId}
      labelledBy={resolvedLabelledBy ?? (title ? titleId : undefined)}
      label={title ? undefined : resolvedLabel}
      describedBy={resolvedDescribedBy}
      qa={qa}
      size={size}
      maxWidth={maxWidth}
      width={width}
      fullWidth={fullWidth}
      variant={variant}
      placement={placement}
      contentOverflow={contentOverflow}
      disableEscapeKeyDown={disableEscapeKeyDown || preventClose}
      disableOutsideClick={disableOutsideClick || preventClose}
      initialFocus={initialFocus}
      returnFocus={returnFocus}
      onEscapeKeyDown={onEscapeKeyDown}
      className={className}
      hasCloseButton={hasCloseButton}
      closeLabel={closeLabel}
      id={id}
    >
      {title ? <DialogHeader caption={title} subtitle={subtitle} /> : null}
      <DialogBody>{children}</DialogBody>
      {footer ? (
        <div className={clsx(styles.footer, 'g-dialog-footer', footerClassName)}>
          {footer}
        </div>
      ) : null}
    </DialogRoot>
  );
}

export interface AppDrawerProps extends Omit<AppDialogProps, 'title' | 'footer' | 'variant' | 'size' | 'onClose'> {
  'aria-label'?: string;
  'aria-labelledby'?: string;
  'aria-describedby'?: string;
  open: boolean;
  onOpenChange?: (open: boolean) => void;
  onClose?: () => void;
  placement?: AppDrawerPlacement;
  size?: number | string;
  contentOverflow?: 'visible' | 'auto';
  contentClassName?: string;
  hasCloseButton?: boolean;
  width?: number | string;
}

/**
 * Совместимая обёртка над AppDialog с variant="offcanvas" для старых
 * Drawer-интерфейсов (open/onOpenChange/placement/size).
 */
export function AppDrawer({
  open,
  onOpenChange,
  onClose,
  placement = 'left',
  size,
  contentOverflow = 'visible',
  contentClassName,
  children,
  'aria-label': ariaLabelProp,
  'aria-labelledby': ariaLabelledByProp,
  'aria-describedby': ariaDescribedByProp,
  ariaLabel,
  ariaLabelledBy,
  ariaDescribedBy,
  qa,
  className,
  disableEscapeKeyDown = false,
  disableOutsideClick = false,
  initialFocus,
  returnFocus,
  onEscapeKeyDown,
  id,
  hasCloseButton = false,
  width,
}: AppDrawerProps) {
  const generatedId = useId();
  const titleId = `app-drawer-title-${generatedId}`;
  const resolvedLabel = ariaLabel ?? ariaLabelProp;
  const resolvedLabelledBy = ariaLabelledBy ?? ariaLabelledByProp;
  const resolvedDescribedBy = ariaDescribedBy ?? ariaDescribedByProp;
  const requestClose = () => {
    onOpenChange?.(false);
    onClose?.();
  };

  return (
    <DialogRoot
      open={Boolean(open)}
      onRequestClose={requestClose}
      titleId={titleId}
      labelledBy={resolvedLabelledBy}
      label={resolvedLabelledBy ? undefined : resolvedLabel}
      describedBy={resolvedDescribedBy}
      qa={qa}
      size={size != null ? size : 'm'}
      variant="offcanvas"
      placement={placement}
      width={width ?? size}
      contentOverflow={contentOverflow}
      disableEscapeKeyDown={disableEscapeKeyDown}
      disableOutsideClick={disableOutsideClick}
      initialFocus={initialFocus}
      returnFocus={returnFocus}
      onEscapeKeyDown={onEscapeKeyDown}
      className={className}
      contentClassName={clsx(styles.offcanvasScroll, contentClassName)}
      hasCloseButton={hasCloseButton}
      closeLabel="Закрыть"
      id={id}
    >
      {children}
    </DialogRoot>
  );
}
