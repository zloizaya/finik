'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button, Icon } from '@gravity-ui/uikit';
import { ChevronLeft, ChevronRight } from '@gravity-ui/icons';
import styles from './board-scroll.module.css';

export interface BoardScrollProps {
  children: ReactNode;
  /** Prefix for data-qa hooks: `${qaPrefix}-scroll-wrapper`, `-board-scroll`, `-scroll-left`… */
  qaPrefix?: string;
  /** Distance of one left/right scroll click in px. */
  step?: number;
  /** Re-check shadows when columns change without resizing the container. */
  refreshKey?: string | number;
}

/** Horizontal board scroller with edge shadows and arrow navigation. */
export function BoardScroll({ children, qaPrefix = 'board', step = 316, refreshKey }: BoardScrollProps) {
  const scrollRef = useRef<HTMLDivElement>(null);
  const [canScrollLeft, setCanScrollLeft] = useState(false);
  const [canScrollRight, setCanScrollRight] = useState(false);

  useEffect(() => {
    const el = scrollRef.current;
    if (!el) return;

    const check = () => {
      const maxScrollLeft = el.scrollWidth - el.clientWidth;
      setCanScrollLeft(el.scrollLeft > 1);
      setCanScrollRight(el.scrollLeft < maxScrollLeft - 1);
    };

    check();
    el.addEventListener('scroll', check, { passive: true });
    window.addEventListener('resize', check);

    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(check);
    observer?.observe(el);

    return () => {
      el.removeEventListener('scroll', check);
      window.removeEventListener('resize', check);
      observer?.disconnect();
    };
  }, [refreshKey]);

  const scrollBy = (direction: -1 | 1) => {
    const el = scrollRef.current;
    if (!el) return;
    const delta = direction * step;
    if (typeof el.scrollBy === 'function') {
      el.scrollBy({ left: delta, behavior: 'smooth' });
    } else {
      el.scrollLeft += delta;
    }
  };

  return (
    <div className={styles.scrollWrapper} data-qa={`${qaPrefix}-scroll-wrapper`}>
      <div ref={scrollRef} className={styles.boardScroll} data-qa={`${qaPrefix}-board-scroll`}>
        {children}
      </div>

      {canScrollLeft ? (
        <div className={styles.scrollShadowLeft} data-qa={`${qaPrefix}-scroll-shadow-left`} aria-hidden="true" />
      ) : null}
      {canScrollRight ? (
        <div className={styles.scrollShadowRight} data-qa={`${qaPrefix}-scroll-shadow-right`} aria-hidden="true" />
      ) : null}

      {canScrollLeft || canScrollRight ? (
        <>
          <Button
            view="normal"
            size="s"
            className={`${styles.scrollNavButton} ${styles.scrollNavLeft}`}
            onClick={() => scrollBy(-1)}
            disabled={!canScrollLeft}
            aria-label="Прокрутить влево"
            qa={`${qaPrefix}-scroll-left`}
          >
            <Icon data={ChevronLeft} size={16} />
          </Button>
          <Button
            view="normal"
            size="s"
            className={`${styles.scrollNavButton} ${styles.scrollNavRight}`}
            onClick={() => scrollBy(1)}
            disabled={!canScrollRight}
            aria-label="Прокрутить вправо"
            qa={`${qaPrefix}-scroll-right`}
          >
            <Icon data={ChevronRight} size={16} />
          </Button>
        </>
      ) : null}
    </div>
  );
}
