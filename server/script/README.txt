script/ 目录说明
================

本目录存放【杂物】：

- seed_demo.php   本地演示数据生成脚本（手动执行，应用不调用）
- gen_cert.sh     自签名证书生成脚本（手动执行）
- certs/          脚本生成物（已被 .gitignore 忽略）

约束：
1. 本目录内任何文件都不允许被 index.php / api / core / middleware 引用或依赖。
2. 不参与自动加载（不在 Bridge\ 命名空间映射范围内）。
3. 可以随时整目录删除而不影响应用运行。
