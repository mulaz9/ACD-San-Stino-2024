const socialFeedRoot = document.querySelector("#social_feed .facebook_feed_slider");

if (socialFeedRoot) {
  const carouselQuery = window.matchMedia("(max-width: 1023px)");
  let socialFeedSwiper = null;

  const syncSocialFeedCarousel = () => {
    if (carouselQuery.matches) {
      if (socialFeedSwiper) {
        return;
      }

      socialFeedSwiper = new Swiper(socialFeedRoot, {
        direction: "horizontal",
        speed: 600,
        slidesPerView: 1,
        spaceBetween: 16,
        watchOverflow: true,
        breakpoints: {
          768: {
            slidesPerView: 2,
            spaceBetween: 24,
          },
        },
        navigation: {
          nextEl: "#social_feed .swiper-button-next",
          prevEl: "#social_feed .swiper-button-prev",
        },
        pagination: {
          el: "#social_feed .swiper-pagination",
          clickable: true,
        },
      });
      return;
    }

    if (socialFeedSwiper) {
      socialFeedSwiper.destroy(true, true);
      socialFeedSwiper = null;
    }
  };

  const textOverflows = (element) => {
    return !!(element && element.scrollHeight > element.clientHeight + 1);
  };

  const collapsedTextHeight = (description) => {
    const lineHeight = parseFloat(window.getComputedStyle(description).lineHeight);
    return Math.round((lineHeight || 26) * 3);
  };

  const followSwiperHeight = () => {
    if (!socialFeedSwiper) {
      return;
    }
    const started = performance.now();
    const tick = (now) => {
      if (!socialFeedSwiper) {
        return;
      }
      socialFeedSwiper.update();
      if (now - started < 480) {
        window.requestAnimationFrame(tick);
      }
    };
    window.requestAnimationFrame(tick);
  };

  const animateDescription = (description, expand) => {
    const collapsed = collapsedTextHeight(description);
    const current = Math.round(description.getBoundingClientRect().height);

    description.classList.add("is_animating");
    description.style.maxHeight = current + "px";

    if (expand) {
      description.classList.add("is_expanded");
    }

    window.requestAnimationFrame(() => {
      description.style.maxHeight = (expand ? description.scrollHeight : collapsed) + "px";
    });

    const onEnd = (event) => {
      if (event.propertyName !== "max-height") {
        return;
      }
      description.removeEventListener("transitionend", onEnd);
      description.classList.remove("is_animating");
      if (expand) {
        description.style.maxHeight = description.scrollHeight + "px";
      } else {
        description.classList.remove("is_expanded");
        description.style.maxHeight = "";
      }
      if (socialFeedSwiper) {
        socialFeedSwiper.update();
      }
    };

    description.removeEventListener("transitionend", description._acdTextEnd);
    description._acdTextEnd = onEnd;
    description.addEventListener("transitionend", onEnd);
    followSwiperHeight();
  };

  const markExpandable = () => {
    socialFeedRoot.querySelectorAll(".description_wrap").forEach((wrap) => {
      const title = wrap.querySelector(".post_title");
      const description = wrap.querySelector(".description");
      const button = wrap.querySelector(".read_more");
      if (!button) {
        return;
      }

      const wasExpanded = wrap.classList.contains("is_expanded");
      wrap.classList.remove("is_expanded");
      if (title) {
        title.classList.remove("is_expanded");
      }
      if (description) {
        description.classList.remove("is_expanded");
        description.style.maxHeight = "";
      }

      const expandable = textOverflows(description) || textOverflows(title);
      button.hidden = !expandable;
      if (!expandable) {
        return;
      }

      if (wasExpanded) {
        wrap.classList.add("is_expanded");
        if (title) {
          title.classList.add("is_expanded");
        }
        if (description) {
          description.classList.add("is_expanded");
          description.style.maxHeight = description.scrollHeight + "px";
        }
      }
      button.textContent = wasExpanded ? "Riduci" : "Leggi tutto";
      button.setAttribute("aria-expanded", wasExpanded ? "true" : "false");
    });
  };

  socialFeedRoot.querySelectorAll(".read_more").forEach((button) => {
    button.addEventListener("click", () => {
      const wrap = button.parentElement;
      const expanded = wrap.classList.toggle("is_expanded");
      const title = wrap.querySelector(".post_title");
      const description = wrap.querySelector(".description");
      if (title) {
        title.classList.toggle("is_expanded", expanded);
      }
      if (description) {
        animateDescription(description, expanded);
      }
      button.textContent = expanded ? "Riduci" : "Leggi tutto";
      button.setAttribute("aria-expanded", expanded ? "true" : "false");
      if (socialFeedSwiper) {
        socialFeedSwiper.update();
      }
    });
  });

  socialFeedRoot.querySelectorAll(".description").forEach((description) => {
    description.addEventListener("click", () => {
      const button = description.parentElement.querySelector(".read_more");
      if (button && !button.hidden) {
        button.click();
      }
    });
  });

  syncSocialFeedCarousel();
  markExpandable();
  window.addEventListener("load", markExpandable);
  carouselQuery.addEventListener("change", () => {
    syncSocialFeedCarousel();
    markExpandable();
  });
}
