import { Activity, Children, Component, Fragment, Profiler, PureComponent, StrictMode, cloneElement, createElement, forwardRef, isValidElement, memo } from "react";
import { Fragment as Fragment$1, jsx, jsxs } from "react/jsx-runtime";
// tests/react/fizz/elements.jsx
const text = () => "a < b & \"c\" 'd'";
const numbers = () => [
	1,
	2.5,
	-0,
	1e21,
	NaN,
	10n,
	"x",
	"",
	null,
	void 0,
	true,
	false,
	"y"
];
const attributes = () => /* @__PURE__ */ jsxs("div", {
	className: "a b",
	id: "x",
	title: "a\"b",
	tabIndex: 0,
	hidden: true,
	"aria-hidden": false,
	"aria-label": "l",
	"data-foo": true,
	"data-n": 5,
	"data-u": void 0,
	role: "button",
	onClick: () => {},
	foo: "bar",
	bool: true,
	fn: () => {},
	sym: Symbol("x"),
	dir: "ltr",
	contentEditable: true,
	draggable: false,
	spellCheck: "true",
	lang: "en",
	itemScope: true,
	itemProp: "x",
	suppressHydrationWarning: true,
	children: [
		/* @__PURE__ */ jsx("b", { children: "1" }),
		" 2 ",
		3,
		4
	]
});
const styles = () => /* @__PURE__ */ jsx("div", {
	style: {
		color: "red",
		fontSize: 12,
		lineHeight: 1.5,
		"--foo": 3,
		"--bar": "a\"b",
		WebkitTransition: "all",
		msTransform: "x",
		marginTop: 0,
		flexGrow: 2,
		padding: null,
		margin: void 0,
		border: false,
		display: "",
		width: " 10px ",
		gridRow: 3,
		zIndex: 5,
		opacity: .5,
		height: -5
	},
	children: /* @__PURE__ */ jsx("p", { style: {} })
});
const voids = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx("br", {}),
	/* @__PURE__ */ jsx("hr", { className: "x" }),
	/* @__PURE__ */ jsx("img", {
		src: "a.png",
		alt: ""
	}),
	/* @__PURE__ */ jsx("input", {}),
	/* @__PURE__ */ jsx("col", { span: 2 }),
	/* @__PURE__ */ jsx("wbr", {}),
	/* @__PURE__ */ jsx("source", { src: "x" }),
	/* @__PURE__ */ jsx("track", {}),
	/* @__PURE__ */ jsx("area", {}),
	/* @__PURE__ */ jsx("embed", {}),
	/* @__PURE__ */ jsx("param", { name: "x" })
] });
const booleans = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx("input", {
		disabled: true,
		checked: true,
		readOnly: true,
		required: true,
		multiple: true,
		autoFocus: true
	}),
	/* @__PURE__ */ jsx("button", {
		disabled: false,
		formNoValidate: true,
		children: "x"
	}),
	/* @__PURE__ */ jsx("video", {
		controls: true,
		autoPlay: true,
		loop: true,
		muted: true,
		playsInline: false
	}),
	/* @__PURE__ */ jsx("details", {
		open: true,
		children: /* @__PURE__ */ jsx("summary", { children: "s" })
	}),
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: "a.js",
		onLoad: () => {}
	}),
	/* @__PURE__ */ jsx("ol", {
		start: 3,
		reversed: true
	}),
	/* @__PURE__ */ jsx("td", {
		rowSpan: 0,
		colSpan: 2
	}),
	/* @__PURE__ */ jsx("textarea", {
		rows: 0,
		cols: 5
	}),
	/* @__PURE__ */ jsx("a", { download: true }),
	/* @__PURE__ */ jsx("a", { download: "x" }),
	/* @__PURE__ */ jsx("a", { download: false }),
	/* @__PURE__ */ jsx("input", {
		capture: "user",
		size: 0
	})
] });
const svg = () => /* @__PURE__ */ jsxs("svg", {
	viewBox: "0 0 10 10",
	xmlns: "http://www.w3.org/2000/svg",
	xmlnsXlink: "x",
	strokeWidth: 2,
	fillOpacity: ".5",
	preserveAspectRatio: "none",
	focusable: "false",
	children: [
		/* @__PURE__ */ jsx("path", {
			d: "M0",
			strokeLinecap: "round",
			clipPath: "url(#a)"
		}),
		/* @__PURE__ */ jsx("use", {
			xlinkHref: "#a",
			href: "#b"
		}),
		/* @__PURE__ */ jsx("linearGradient", {
			gradientTransform: "x",
			id: "g",
			children: /* @__PURE__ */ jsx("stop", { stopColor: "red" })
		}),
		/* @__PURE__ */ jsx("foreignObject", { children: /* @__PURE__ */ jsx("div", {
			tabIndex: -1,
			children: "x"
		}) }),
		/* @__PURE__ */ jsx("title", { children: "t" }),
		/* @__PURE__ */ jsx("style", { children: "a > b {}" })
	]
});
const math = () => /* @__PURE__ */ jsxs("math", { children: [/* @__PURE__ */ jsx("mi", { children: "x" }), /* @__PURE__ */ jsx("annotation-xml", {
	encoding: "x",
	children: /* @__PURE__ */ jsx("p", { children: "y" })
})] });
const urls = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx("a", {
		href: "javascript:alert(1)",
		children: "x"
	}),
	/* @__PURE__ */ jsx("a", {
		href: " java\\nscript:alert(1)",
		children: "x"
	}),
	/* @__PURE__ */ jsx("a", {
		href: "",
		children: "e"
	}),
	/* @__PURE__ */ jsx("a", {
		href: "/a?b=1&c=2",
		children: "x"
	}),
	/* @__PURE__ */ jsx("img", {
		src: "",
		alt: "x"
	}),
	/* @__PURE__ */ jsx("form", { action: "javascript:x" }),
	/* @__PURE__ */ jsx("iframe", { src: "javascript:x" }),
	/* @__PURE__ */ jsx("object", { data: "" }),
	/* @__PURE__ */ jsx("object", { data: "x" }),
	/* @__PURE__ */ jsx("a", { href: null }),
	/* @__PURE__ */ jsx("a", {
		href: "",
		className: "b",
		title: "c",
		children: "k"
	})
] });
const customElement = () => /* @__PURE__ */ jsx("my-el", {
	className: "a",
	foo: "bar",
	fooBar: "x",
	bool: true,
	no: false,
	obj: { a: 1 },
	fn: () => {},
	onClick: () => {},
	num: 3,
	style: { color: "red" },
	nil: null,
	ref: null,
	children: "x"
});
const isAttribute = () => /* @__PURE__ */ jsx("button", {
	is: "x-y",
	className: "a",
	children: "x"
});
const innerHTML = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx("div", { dangerouslySetInnerHTML: { __html: "<b>x</b>" } }),
	/* @__PURE__ */ jsx("p", { dangerouslySetInnerHTML: { __html: null } }),
	/* @__PURE__ */ jsx("script", { dangerouslySetInnerHTML: { __html: "a<\/script>" } }),
	/* @__PURE__ */ jsx("script", { children: "if (a < b) \"<\/script><SCRIPT>\"" }),
	/* @__PURE__ */ jsx("style", { children: "</style><STYLE> a > b" }),
	/* @__PURE__ */ jsx("style", { dangerouslySetInnerHTML: { __html: "x" } })
] });
const pre = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx("pre", { children: "\nx" }),
	/* @__PURE__ */ jsx("pre", { children: "x" }),
	/* @__PURE__ */ jsxs("pre", { children: ["\n", "y"] }),
	/* @__PURE__ */ jsx("listing", { children: "\nz" }),
	/* @__PURE__ */ jsx("textarea", { defaultValue: "\nq" }),
	/* @__PURE__ */ jsx("pre", { dangerouslySetInnerHTML: { __html: "\nx" } })
] });
const texts = () => /* @__PURE__ */ jsxs("p", { children: [
	"a",
	"b",
	/* @__PURE__ */ jsx("b", { children: "c" }),
	"d",
	"",
	"e",
	0,
	["f", [
		"g",
		/* @__PURE__ */ jsx("i", { children: "h" }, "1"),
		"i"
	]]
] });
const nested = () => /* @__PURE__ */ jsx("ul", { children: [
	1,
	2,
	3
].map((n) => /* @__PURE__ */ jsxs("li", { children: [
	n,
	" ",
	n * 2
] }, n)) });
const iterables = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ new Set(["a", "b"]),
	/* @__PURE__ */ new Map([["k", "v"]]),
	(function* () {
		yield "x";
		yield /* @__PURE__ */ jsx("b", { children: "y" }, "1");
	})()
] });
const title = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsxs("title", { children: ["a < ", "b"] }), /* @__PURE__ */ jsx("p", { children: "x" })] });
const titleOne = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx("title", { children: `a 1 < b` }), "x"] });
const wrappers = () => /* @__PURE__ */ jsx(StrictMode, { children: /* @__PURE__ */ jsx(Profiler, {
	id: "x",
	onRender: () => {},
	children: /* @__PURE__ */ jsxs(Fragment, { children: [
		"x",
		/* @__PURE__ */ jsx(Activity, { children: "y" }),
		/* @__PURE__ */ jsx(Activity, {
			mode: "hidden",
			children: "z"
		}),
		/* @__PURE__ */ jsx(Activity, {
			mode: "visible",
			children: /* @__PURE__ */ jsx("b", { children: "w" })
		})
	] }, "a")
}) });
const Memo = memo(({ a }) => /* @__PURE__ */ jsx("i", { children: a }));
const Ref = forwardRef((props, ref) => /* @__PURE__ */ jsxs("b", {
	ref,
	...props,
	children: [String(ref === null), "ref" in props ? "has" : "no"]
}));
function Plain(props) {
	return /* @__PURE__ */ jsxs("u", { children: [Object.keys(props).join(), typeof props.ref] });
}
const components = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx(Memo, { a: 1 }),
	/* @__PURE__ */ jsx(Ref, { id: "x" }),
	/* @__PURE__ */ jsx(Ref, {
		id: "x",
		ref: { current: null }
	}),
	/* @__PURE__ */ jsx(Plain, {
		a: 1,
		ref: () => {},
		children: "c"
	}, "k"),
	/* @__PURE__ */ jsx(Plain, {})
] });
const M2 = memo(Ref);
const memoRef = () => /* @__PURE__ */ jsx(M2, { id: "1" });
var A = class extends Component {
	static defaultProps = { d: "def" };
	state = { n: 1 };
	static getDerivedStateFromProps(props, state) {
		return { m: props.d + state.n };
	}
	render() {
		return /* @__PURE__ */ jsxs("p", { children: [
			this.props.d,
			this.state.n,
			this.state.m,
			String(this.context && Object.keys(this.context).length)
		] });
	}
};
var B = class extends PureComponent {
	constructor(props) {
		super(props);
		this.state = { a: 1 };
		this.h = this.h.bind(this);
	}
	h() {
		return this.state.a;
	}
	UNSAFE_componentWillMount() {
		this.setState({ b: 2 });
		this.setState((s, p) => ({ a: s.a + s.b + p.x }));
	}
	componentDidMount() {
		throw new Error("no");
	}
	render() {
		return [
			this.h(),
			this.state.b,
			this instanceof PureComponent,
			this instanceof Component,
			this.isPureReactComponent
		].map(String).join();
	}
};
var NoState = class extends Component {
	render() {
		return /* @__PURE__ */ jsxs("i", { children: [String(this.state), this.props.children] });
	}
};
const classes = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsx(A, {}),
	/* @__PURE__ */ jsx(A, { d: "z" }),
	/* @__PURE__ */ jsx(B, { x: 10 }),
	/* @__PURE__ */ jsx(NoState, { children: "q" })
] });
function Old(props) {
	this.props = props;
}
Old.prototype = Object.create(Component.prototype);
Old.prototype.render = function() {
	return this.props.x;
};
const oldClass = () => /* @__PURE__ */ jsx(Old, { x: "old" });
const Kids = ({ children }) => /* @__PURE__ */ jsxs("ul", {
	"data-count": Children.count(children),
	children: [Children.map(children, (c, i) => isValidElement(c) ? cloneElement(c, {
		i,
		className: "c"
	}, c.key, c.props.children) : [c, i]), /* @__PURE__ */ jsx("li", { children: Children.toArray(children).map((c) => isValidElement(c) ? c.key : typeof c).join("|") })]
});
const children = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [
	/* @__PURE__ */ jsxs(Kids, { children: [
		/* @__PURE__ */ jsx("li", { children: "1" }),
		"text",
		null,
		false,
		5,
		/* @__PURE__ */ jsx("li", { children: "2" }, "a/b=:"),
		/* @__PURE__ */ jsx(Fragment$1, { children: "x" }),
		[/* @__PURE__ */ jsx("li", { children: "3" }, "1"), [/* @__PURE__ */ jsx("li", { children: "4" }, "1")]]
	] }),
	/* @__PURE__ */ jsx(Kids, {}),
	/* @__PURE__ */ jsx(Kids, { children: [] })
] });
const keys = () => {
	const out = [];
	Children.forEach([
		/* @__PURE__ */ jsx("a", {}, "x"),
		"a",
		null,
		void 0
	], (c, i) => out.push(String(c?.key ?? c) + i));
	const l = Children.map([/* @__PURE__ */ jsx("a", {}, "x"), /* @__PURE__ */ jsx("b", {})], (c) => [
		c,
		/* @__PURE__ */ jsx("i", {}, "y"),
		/* @__PURE__ */ jsx("i", {}, "/")
	]).map((c) => c.key);
	let e;
	try {
		Children.only([]);
	} catch (x) {
		e = x.message;
	}
	return [
		...out,
		...l,
		e,
		Children.only(/* @__PURE__ */ jsx("b", {})).type
	].join(" ");
};
const create = () => createElement("div", {
	id: "a",
	key: "k",
	children: "no"
}, "x", createElement("b", null), createElement(Plain, { key: 1 }, 1, 2));
const unicode = () => /* @__PURE__ */ jsx("p", {
	title: "日本語 😀",
	children: "日本語 😀 é \\u0000"
});
const longText = () => /* @__PURE__ */ jsxs("div", { children: ["lorem ".repeat(3e3), /* @__PURE__ */ jsx("p", { children: "x".repeat(20) })] });
const documentCase = () => /* @__PURE__ */ jsxs("html", {
	lang: "en",
	children: [/* @__PURE__ */ jsxs("head", { children: [/* @__PURE__ */ jsx("title", { children: "t" }), /* @__PURE__ */ jsx("meta", {
		name: "a",
		content: "b"
	})] }), /* @__PURE__ */ jsx("body", {
		className: "x",
		children: /* @__PURE__ */ jsx("p", { children: "hi" })
	})]
});
const documentNoHead = () => /* @__PURE__ */ jsx("html", { children: /* @__PURE__ */ jsxs("body", { children: [
	/* @__PURE__ */ jsx("title", { children: "t" }),
	/* @__PURE__ */ jsx("meta", { charSet: "utf-8" }),
	/* @__PURE__ */ jsx("meta", {
		name: "viewport",
		content: "w"
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "icon",
		href: "i"
	}),
	"x"
] }) });
const headOnly = () => /* @__PURE__ */ jsxs(Fragment$1, { children: [/* @__PURE__ */ jsx("head", { children: /* @__PURE__ */ jsx("meta", { name: "x" }) }), /* @__PURE__ */ jsx("p", { children: "1" })] });
export { attributes, booleans, children, classes, components, create, customElement, documentCase, documentNoHead, headOnly, innerHTML, isAttribute, iterables, keys, longText, math, memoRef, nested, numbers, oldClass, pre, styles, svg, text, texts, title, titleOne, unicode, urls, voids, wrappers };
